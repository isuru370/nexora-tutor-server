<?php

namespace App\Services\Classes;

use App\Models\CategoryType;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\TutorClass;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;
use App\Models\Enrollment;
use App\Models\ClassSession;
use App\Models\ClassCategory;

/**
 * Creates a whole class in one go (mobile app and web use the same code):
 * grade + subject (reused) -> class -> categories -> schedules (days) + fee options
 * -> weekly class days.
 */
class ClassService
{
    public function __construct(protected SessionGenerator $sessions)
    {
    }

    /**
     * @param  array  $data  validated by StoreClassRequest
     */
    public function create(array $data): TutorClass
    {
        // Sent again by the phone after a lost connection: return the first one
        if (! empty($data['client_uuid'])) {
            $existing = TutorClass::query()->where('client_uuid', $data['client_uuid'])->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data) {
            $class = TutorClass::create([
                'client_uuid' => $data['client_uuid'] ?? null,
                'name' => $data['name'],
                'grade_id' => $this->gradeId($data['grade'] ?? null),
                'subject_id' => $this->subjectId($data['subject'] ?? null),
                'tutor_percent' => self::percent($data),
            ]);

            foreach (array_values($data['categories']) as $i => $item) {
                $type = CategoryType::findOrMake($item['name']);

                $category = $class->categories()->create([
                    'category_type_id' => $type->id,
                    'name' => $type->name,
                    'fee_type' => $item['fee_type'],
                    'sort_order' => $i,
                ]);

                // One schedule per day of the week the category meets
                $schedules = [];
                foreach (array_values($item['schedules']) as $day) {
                    $schedules[] = $category->schedules()->create([
                        'day_of_week' => (int) $day['day_of_week'],
                        'start_time' => $day['start_time'],
                        'end_time' => $day['end_time'],
                        'start_month' => $item['start_month'].'-01',
                        'end_month' => $item['end_month'].'-01',
                        'hall' => filled($day['hall'] ?? null) ? $day['hall'] : null,
                    ]);
                }

                $options = array_values($item['fee_options']);
                $defaultIndex = collect($options)->search(fn ($o) => ! empty($o['is_default']));
                $defaultIndex = $defaultIndex === false ? 0 : $defaultIndex;

                foreach ($options as $j => $option) {
                    $category->feeOptions()->create([
                        'name' => $option['name'],
                        'amount' => $option['amount'],
                        'is_default' => $j === $defaultIndex,
                        'sort_order' => $j,
                    ]);
                }

                foreach ($schedules as $schedule) {
                    $this->sessions->generate($schedule, $class->id);
                }
            }

            return $class;
        });
    }

    /**
     * Edit a class (same data as create, with ids of what exists).
     *
     *   - name / grade / subject change
     *   - fee change: used for every payment from now (old receipts keep their amount)
     *   - day / time / hall / months change: class days from today are made again;
     *     days already held (and today's with attendance) stay as they were
     *   - a category left out is hidden: no new class days, its students leave
     *     it (is_active = false); payments and attendance stay
     *   - a fee option students use cannot be removed
     */
    public function update(TutorClass $class, array $data): TutorClass
    {
        return DB::transaction(function () use ($class, $data) {
            $class->update([
                'name' => $data['name'],
                'grade_id' => $this->gradeId($data['grade'] ?? null),
                'subject_id' => $this->subjectId($data['subject'] ?? null),
                // Counts for payments from now on (old receipts keep their split)
                'tutor_percent' => array_key_exists('tutor_percent', $data) ? self::percent($data) : $class->tutor_percent,
            ]);

            $existing = $class->categories()->where('is_active', true)->with('schedules', 'feeOptions')->get()->keyBy('id');
            $kept = [];

            foreach (array_values($data['categories']) as $i => $item) {
                $category = isset($item['id']) ? $existing->get((int) $item['id']) : null;
                if (isset($item['id']) && ! $category) {
                    throw ValidationException::withMessages(["categories.$i.id" => 'This category is not in the class.']);
                }

                $type = CategoryType::findOrMake($item['name']);

                if ($category) {
                    if ($category->fee_type !== $item['fee_type'] && $this->hasStudents($category)) {
                        throw ValidationException::withMessages([
                            "categories.$i.fee_type" => $category->name.' has students: the fee type (monthly / per day) cannot change.',
                        ]);
                    }
                    $category->update(['category_type_id' => $type->id, 'name' => $type->name, 'fee_type' => $item['fee_type'], 'sort_order' => $i]);
                    $kept[] = $category->id;
                } else {
                    $category = $class->categories()->create([
                        'category_type_id' => $type->id,
                        'name' => $type->name,
                        'fee_type' => $item['fee_type'],
                        'sort_order' => $i,
                    ]);
                }

                $this->saveSchedules($class, $category, $item, $i);
                $this->saveFeeOptions($category, array_values($item['fee_options']), $i);
            }

            // Categories left out: hidden
            foreach ($existing->except($kept) as $category) {
                $this->removeFutureDays(ClassSession::query()->where('class_category_id', $category->id));
                $category->update(['is_active' => false]);
                Enrollment::query()->where('class_category_id', $category->id)->update(['is_active' => false]);
            }

            return $class->fresh();
        });
    }

    private function saveSchedules(TutorClass $class, ClassCategory $category, array $item, int $i): void
    {
        $today = CarbonImmutable::today();
        $old = $category->schedules()->get()->keyBy('id');
        $kept = [];

        foreach (array_values($item['schedules']) as $j => $day) {
            $values = [
                'day_of_week' => (int) $day['day_of_week'],
                'start_time' => $day['start_time'],
                'end_time' => $day['end_time'],
                'start_month' => $item['start_month'].'-01',
                'end_month' => $item['end_month'].'-01',
                'hall' => filled($day['hall'] ?? null) ? $day['hall'] : null,
            ];

            $schedule = isset($day['id']) ? $old->get((int) $day['id']) : null;
            if (isset($day['id']) && ! $schedule) {
                throw ValidationException::withMessages(["categories.$i.schedules.$j.id" => 'This day is not in the category.']);
            }

            if ($schedule) {
                $kept[] = $schedule->id;
                $before = [
                    $schedule->day_of_week, substr((string) $schedule->start_time, 0, 5), substr((string) $schedule->end_time, 0, 5),
                    $schedule->hall, $schedule->start_month->format('Y-m'), $schedule->end_month->format('Y-m'),
                ];
                $after = [$values['day_of_week'], $values['start_time'], $values['end_time'], $values['hall'], $item['start_month'], $item['end_month']];
                if ($before === $after) {
                    continue;
                }

                // Made again from today; days already held stay
                $this->removeFutureDays(ClassSession::query()->where('class_schedule_id', $schedule->id));
                $schedule->update($values);
            } else {
                $schedule = $category->schedules()->create($values);
            }

            $this->sessions->generate($schedule, $class->id, $today);
        }

        foreach ($old->except($kept) as $schedule) {
            $this->removeFutureDays(ClassSession::query()->where('class_schedule_id', $schedule->id));
            $schedule->delete();
        }
    }

    private function saveFeeOptions(ClassCategory $category, array $options, int $i): void
    {
        $old = $category->feeOptions()->get()->keyBy('id');
        $default = collect($options)->search(fn ($o) => ! empty($o['is_default']));
        $default = $default === false ? 0 : $default;
        $kept = [];

        foreach ($options as $j => $option) {
            $values = ['name' => $option['name'], 'amount' => $option['amount'], 'is_default' => $j === $default, 'sort_order' => $j];
            $fee = isset($option['id']) ? $old->get((int) $option['id']) : null;
            if (isset($option['id']) && ! $fee) {
                throw ValidationException::withMessages(["categories.$i.fee_options.$j.id" => 'This fee is not in the category.']);
            }
            if ($fee) {
                $fee->update($values);
                $kept[] = $fee->id;
            } else {
                $category->feeOptions()->create($values);
            }
        }

        foreach ($old->except($kept) as $fee) {
            $users = Enrollment::query()->where('fee_option_id', $fee->id)->where('is_active', true)->count();
            if ($users > 0) {
                throw ValidationException::withMessages([
                    "categories.$i.fee_options" => "{$users} student(s) pay \"{$fee->name}\": change their fee first, then remove it.",
                ]);
            }
            $fee->delete();
        }
    }

    /** Class days from today with no attendance and no fee paid for that day */
    private function removeFutureDays($sessions): void
    {
        $sessions->where('date', '>=', today()->toDateString())
            ->whereDoesntHave('attendances')
            ->whereDoesntHave('receiptItems')
            ->delete();
    }

    private function hasStudents(ClassCategory $category): bool
    {
        return Enrollment::query()->where('class_category_id', $category->id)->exists();
    }

    /** Hide the class (its history stays) */
    public function archive(TutorClass $class): void
    {
        $class->update(['is_active' => false]);
        $class->delete();
    }

    /** "11" -> the teacher's grade row (made the first time) */
    protected function gradeId(?string $name): ?int
    {
        $name = trim((string) $name);

        return $name === '' ? null : Grade::query()->firstOrCreate(['name' => $name])->id;
    }

    protected function subjectId(?string $name): ?int
    {
        $name = trim((string) $name);

        return $name === '' ? null : Subject::query()->firstOrCreate(['name' => $name])->id;
    }

    /** The tutor's share: empty = 100 (no institute) */
    private static function percent(array $data): float
    {
        $p = $data['tutor_percent'] ?? null;

        return $p === null || $p === '' ? 100.0 : round(max(1, min(100, (float) $p)), 2);
    }
}
