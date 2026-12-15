<?php

namespace App\Services\Schedule;

use App\Models\Attendance;
use App\Models\ClassCategory;
use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceService;
use App\Services\Classes\SessionGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use App\Services\Sms\SmsService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Class days (used by the app API and the web panel).
 * Days before today cannot be changed. Parents get an SMS on a move or
 * a cancel when the tutor turned it on and has an approved sender ID.
 */
class ScheduleService
{
    public const RULES = [
        'date' => ['required', 'date_format:Y-m-d'],
        'start_time' => ['required', 'date_format:H:i'],
        'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        'hall' => ['nullable', 'string', 'max:100'],
        'note' => ['nullable', 'string', 'max:255'],
    ];

    public const MESSAGES = ['end_time.after' => 'The class must end after it starts.'];

    /** Weekly time change (every week from a day) */
    public const WEEKLY_RULES = [
        'day_of_week' => ['required', 'integer', 'between:1,7'],
        'start_time' => ['required', 'date_format:H:i'],
        'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        'hall' => ['nullable', 'string', 'max:100'],
        'from' => ['required', 'date_format:Y-m-d'],
    ];

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    /**
     * Change a weekly time from [from] onwards, e.g. Saturday 08:00 -> Sunday 14:00.
     *
     * Not touched: days before [from], days with attendance, cancelled days,
     * days changed one by one, extra days. A week that keeps one of those
     * days gets no new day (the class already has its day that week).
     *
     * @return array{schedule: ClassSchedule, removed: int, added: int, kept: int}
     */
    public function changeWeekly(int $scheduleId, array $data): array
    {
        $schedule = ClassSchedule::query()->with('category')->findOrFail($scheduleId);
        $this->notPast($data['from']);

        $start = $data['start_time'];
        $end = $data['end_time'];
        $day = (int) $data['day_of_week'];

        // Not at the same time as another time of this category
        $clash = ClassSchedule::query()
            ->where('class_category_id', $schedule->class_category_id)
            ->where('id', '!=', $schedule->id)
            ->where('day_of_week', $day)
            ->get()
            ->first(fn ($o) => $start < substr($o->end_time, 0, 5) && substr($o->start_time, 0, 5) < $end);
        if ($clash) {
            throw ValidationException::withMessages(['start_time' => 'This time overlaps another time of this class on '.self::DAYS[$day].'.']);
        }

        $old = [
            'day' => (int) $schedule->day_of_week,
            'start' => substr((string) $schedule->start_time, 0, 5),
            'end' => substr((string) $schedule->end_time, 0, 5),
            'hall' => (string) $schedule->hall,
        ];

        return DB::transaction(function () use ($schedule, $data, $start, $end, $day, $old) {
            $future = ClassSession::query()
                ->where('class_schedule_id', $schedule->id)
                ->whereOnDay('date', '>=', $data['from'])
                ->get();

            $marked = Attendance::query()
                ->whereIn('class_session_id', $future->pluck('id'))
                ->pluck('class_session_id')
                ->flip();

            // Kept as they are
            $keep = $future->filter(fn (ClassSession $s) => $s->status === ClassSession::CANCELLED
                || $marked->has($s->id)
                || $s->date->dayOfWeekIso !== $old['day']
                || substr((string) $s->start_time, 0, 5) !== $old['start']
                || substr((string) $s->end_time, 0, 5) !== $old['end']
                || (string) $s->hall !== $old['hall']);

            $removed = ClassSession::query()->whereIn('id', $future->diff($keep)->pluck('id'))->delete();

            $schedule->update([
                'day_of_week' => $day,
                'start_time' => $start,
                'end_time' => $end,
                'hall' => $data['hall'] ?? null,
            ]);

            // New days: from [from] to the end month, not in a week that kept its day
            $keptWeeks = $keep->map(fn (ClassSession $s) => $s->date->format('o-W'))->flip();
            $from = CarbonImmutable::parse($data['from']);
            $first = CarbonImmutable::parse($schedule->start_month)->startOfMonth();
            $dates = array_filter(
                app(SessionGenerator::class)->dates($from->max($first), CarbonImmutable::parse($schedule->end_month)->endOfMonth(), $day),
                fn (string $date) => ! $keptWeeks->has(CarbonImmutable::parse($date)->format('o-W')),
            );

            $now = now();
            ClassSession::query()->insertOrIgnore(array_map(fn (string $date) => [
                'tenant_id' => $schedule->tenant_id,
                'tutor_class_id' => $schedule->category->tutor_class_id,
                'class_category_id' => $schedule->class_category_id,
                'class_schedule_id' => $schedule->id,
                'date' => $date,
                'start_time' => $start,
                'end_time' => $end,
                'hall' => $data['hall'] ?? null,
                'status' => ClassSession::SCHEDULED,
                'is_extra' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], array_values($dates)));

            $fresh = $schedule->fresh(['category.tutorClass']);
            if ($dates !== []) {
                $this->smsWeekly($fresh, CarbonImmutable::parse(min($dates)));
            }

            return ['schedule' => $fresh, 'removed' => $removed, 'added' => count($dates), 'kept' => $keep->count()];
        });
    }

    private function smsWeekly(ClassSchedule $schedule, CarbonImmutable $from): void
    {
        $tenant = Tenant::query()->find($schedule->tenant_id);
        if (! $tenant?->sms_schedule || ! $tenant->canSendSms()) {
            return;
        }
        $numbers = AttendanceService::parentsOf($schedule->class_category_id)->all();
        if ($numbers === []) {
            return;
        }

        $text = sprintf(
            '%s: %s %s class is now on %ss, %s - %s%s from %s.',
            $tenant->name,
            $schedule->category?->tutorClass?->name,
            $schedule->category?->name,
            self::DAYS[(int) $schedule->day_of_week],
            $this->time($schedule->start_time),
            $this->time($schedule->end_time),
            $schedule->hall ? ', '.$schedule->hall : '',
            $from->format('d M'),
        );

        try {
            app(SmsService::class)->withSender($tenant->sms_sender_name)->sendTo($numbers, $text);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function between(string $from, string $to, ?int $classId = null)
    {
        return ClassSession::query()
            ->with('tutorClass:id,name', 'category:id,name')
            ->whereBetween('date', [$from, $to])
            ->when($classId, fn ($q) => $q->where('tutor_class_id', $classId))
            ->orderBy('date')->orderBy('start_time')
            ->get();
    }

    /** Extra day for a category */
    public function addExtra(array $data): ClassSession
    {
        $this->notPast($data['date']);
        $category = ClassCategory::query()->findOrFail($data['class_category_id']);

        $session = ClassSession::create([
            'tutor_class_id' => $category->tutor_class_id,
            'class_category_id' => $category->id,
            'class_schedule_id' => null,
            'date' => $data['date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'hall' => $data['hall'] ?? null,
            'note' => $data['note'] ?? null,
            'status' => ClassSession::SCHEDULED,
            'is_extra' => true,
        ]);

        return $session->load('tutorClass', 'category');
    }

    /** Move / change the time or hall */
    public function change(int $id, array $data): ClassSession
    {
        $model = $this->editable($id);
        $this->notPast($data['date']);

        // The weekly row: one per day
        if ($model->class_schedule_id && $data['date'] !== $model->date->toDateString()
            && ClassSession::query()->where('class_schedule_id', $model->class_schedule_id)->whereOnDay('date', $data['date'])->exists()) {
            throw ValidationException::withMessages(['date' => 'This class already has a day on that date.']);
        }

        $oldDate = $model->date->copy();

        $model->update([
            'date' => $data['date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'hall' => $data['hall'] ?? null,
            'note' => $data['note'] ?? $model->note,
        ]);

        $fresh = $model->fresh(['tutorClass', 'category']);
        $this->smsParents($fresh, sprintf(
            '%s %s class on %s is now on %s, %s - %s%s.',
            $fresh->tutorClass?->name,
            $fresh->category?->name,
            $oldDate->format('D d M'),
            $fresh->date->format('D d M'),
            $this->time($fresh->start_time),
            $this->time($fresh->end_time),
            $fresh->hall ? ', '.$fresh->hall : '',
        ));

        return $fresh;
    }

    public function cancel(int $id, ?string $reason): ClassSession
    {
        $model = $this->editable($id);

        $model->update([
            'status' => ClassSession::CANCELLED,
            'cancelled_at' => now(),
            'note' => $reason ?? $model->note,
        ]);

        $fresh = $model->fresh(['tutorClass', 'category']);
        $this->smsParents($fresh, sprintf(
            '%s %s class on %s is cancelled.%s',
            $fresh->tutorClass?->name,
            $fresh->category?->name,
            $fresh->date->format('D d M'),
            filled($reason) ? ' '.$reason : '',
        ));

        return $fresh;
    }

    public function restore(int $id): ClassSession
    {
        $model = $this->editable($id);
        $model->update(['status' => ClassSession::SCHEDULED, 'cancelled_at' => null]);

        return $model->fresh(['tutorClass', 'category']);
    }

    /** Only today and later */
    public function editable(int $id): ClassSession
    {
        $model = ClassSession::query()->findOrFail($id);

        if (! $model->isEditable()) {
            throw ValidationException::withMessages(['date' => 'Past class days cannot be changed.']);
        }

        return $model;
    }

    private function notPast(string $date): void
    {
        if ($date < ClassSession::today()) {
            throw ValidationException::withMessages(['date' => 'Choose today or a later day.']);
        }
    }

    /** Schedule SMS to the parents. Never stops the change. */
    private function smsParents(ClassSession $session, string $text): void
    {
        $tenant = Tenant::query()->find($session->tenant_id);
        if (! $tenant?->sms_schedule || ! $tenant->canSendSms()) {
            return;
        }

        $numbers = AttendanceService::parentsOf($session->class_category_id)->all();
        if ($numbers === []) {
            return;
        }

        try {
            app(SmsService::class)->withSender($tenant->sms_sender_name)->sendTo($numbers, $tenant->name.': '.$text);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function time(?string $hhmm): string
    {
        return Carbon::createFromFormat('H:i', substr((string) $hhmm, 0, 5))->format('h:i A');
    }
}
