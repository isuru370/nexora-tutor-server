<?php

namespace App\Services\Classes;

use App\Models\CategoryType;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\TutorClass;
use Illuminate\Support\Facades\DB;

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
}
