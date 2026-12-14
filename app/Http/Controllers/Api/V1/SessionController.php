<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClassCategory;
use App\Models\ClassSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Class days (schedule). Days before today cannot be changed.
 *
 *   GET  /api/v1/sessions?from=&to=[&class_id=]   (max 62 days)
 *   POST /api/v1/sessions                      extra day {class_category_id, date, start_time, end_time, hall?, note?}
 *   PUT  /api/v1/sessions/{id}                 move / change time / hall {date, start_time, end_time, hall?, note?}
 *   POST /api/v1/sessions/{id}/cancel          {reason?}
 *   POST /api/v1/sessions/{id}/restore         undo a cancel
 */
class SessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'class_id' => ['nullable', 'integer'],
        ]);

        if (\Illuminate\Support\Carbon::parse($data['from'])->diffInDays(\Illuminate\Support\Carbon::parse($data['to'])) > 62) {
            throw ValidationException::withMessages(['to' => 'Ask for 62 days or less.']);
        }

        $sessions = ClassSession::query()
            ->with('tutorClass:id,name', 'category:id,name')
            ->whereBetween('date', [$data['from'], $data['to']])
            ->when(isset($data['class_id']), fn ($q) => $q->where('tutor_class_id', $data['class_id']))
            ->orderBy('date')->orderBy('start_time')
            ->get();

        return response()->json(['today' => ClassSession::today(), 'data' => $sessions->map->toApi()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, ['class_category_id' => ['required', 'integer']]);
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

        return response()->json(['data' => $session->load('tutorClass', 'category')->toApi()], 201);
    }

    public function update(Request $request, int $session): JsonResponse
    {
        $model = $this->editable($session);
        $data = $this->validated($request);

        // The weekly row: one per day
        if ($model->class_schedule_id && $data['date'] !== $model->date->toDateString()
            && ClassSession::query()->where('class_schedule_id', $model->class_schedule_id)->whereDate('date', $data['date'])->exists()) {
            throw ValidationException::withMessages(['date' => 'This class already has a day on that date.']);
        }

        $before = $model->replicate();
        $before->date = $model->date;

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
            $before->date->format('D d M'),
            $fresh->date->format('D d M'),
            $this->time($fresh->start_time),
            $this->time($fresh->end_time),
            $fresh->hall ? ', '.$fresh->hall : '',
        ));

        return response()->json(['data' => $fresh->toApi()]);
    }

    public function cancel(Request $request, int $session): JsonResponse
    {
        $model = $this->editable($session);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $model->update([
            'status' => ClassSession::CANCELLED,
            'cancelled_at' => now(),
            'note' => $data['reason'] ?? $model->note,
        ]);

        $fresh = $model->fresh(['tutorClass', 'category']);
        $this->smsParents($fresh, sprintf(
            '%s %s class on %s is cancelled.%s',
            $fresh->tutorClass?->name,
            $fresh->category?->name,
            $fresh->date->format('D d M'),
            filled($data['reason'] ?? null) ? ' '.$data['reason'] : '',
        ));

        return response()->json(['data' => $fresh->toApi()]);
    }

    public function restore(int $session): JsonResponse
    {
        $model = $this->editable($session);
        $model->update(['status' => ClassSession::SCHEDULED, 'cancelled_at' => null]);

        return response()->json(['data' => $model->fresh(['tutorClass', 'category'])->toApi()]);
    }

    /** Schedule SMS to the parents (tutor setting + approved sender ID). Never stops the change. */
    private function smsParents(ClassSession $session, string $text): void
    {
        $tenant = \App\Models\Tenant::query()->find($session->tenant_id);
        if (! $tenant?->sms_schedule || ! $tenant->canSendSms()) {
            return;
        }

        $numbers = \App\Services\Attendance\AttendanceService::parentsOf($session->class_category_id)->all();
        if ($numbers === []) {
            return;
        }

        try {
            app(\App\Services\Sms\SmsService::class)->withSender($tenant->sms_sender_name)->sendTo($numbers, $tenant->name.': '.$text);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function time(?string $hhmm): string
    {
        return \Illuminate\Support\Carbon::createFromFormat('H:i', substr((string) $hhmm, 0, 5))->format('h:i A');
    }

    /** Only today and later */
    private function editable(int $id): ClassSession
    {
        $model = ClassSession::query()->findOrFail($id);

        if (! $model->isEditable()) {
            throw ValidationException::withMessages(['date' => 'Past class days cannot be changed.']);
        }

        return $model;
    }

    private function validated(Request $request, array $extra = []): array
    {
        $data = $request->validate($extra + [
            'date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'hall' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['end_time.after' => 'The class must end after it starts.']);

        if ($data['date'] < ClassSession::today()) {
            throw ValidationException::withMessages(['date' => 'Choose today or a later day.']);
        }

        return $data;
    }
}
