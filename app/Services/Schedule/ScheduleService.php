<?php

namespace App\Services\Schedule;

use App\Models\ClassCategory;
use App\Models\ClassSession;
use App\Models\Tenant;
use App\Services\Attendance\AttendanceService;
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
            && ClassSession::query()->where('class_schedule_id', $model->class_schedule_id)->whereDate('date', $data['date'])->exists()) {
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
