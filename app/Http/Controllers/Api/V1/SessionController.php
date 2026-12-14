<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Services\Schedule\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Class days (schedule). Days before today cannot be changed.
 *
 *   GET  /api/v1/sessions?from=&to=[&class_id=]   (max 62 days)
 *   POST /api/v1/sessions                      extra day {class_category_id, date, start_time, end_time, hall?, note?}
 *   PUT  /api/v1/sessions/{id}                 move / change time / hall {date, start_time, end_time, hall?, note?}
 *   POST /api/v1/sessions/{id}/cancel          {reason?}
 *   POST /api/v1/sessions/{id}/restore         undo a cancel
 *   PUT  /api/v1/schedules/{id}/weekly         every week from a day {day_of_week, start_time, end_time, hall?, from}
 */
class SessionController extends Controller
{
    public function __construct(private ScheduleService $schedule) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'class_id' => ['nullable', 'integer'],
        ]);

        if (Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) > 62) {
            throw ValidationException::withMessages(['to' => 'Ask for 62 days or less.']);
        }

        $sessions = $this->schedule->between($data['from'], $data['to'], $data['class_id'] ?? null);

        return response()->json(['today' => ClassSession::today(), 'data' => $sessions->map->toApi()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['class_category_id' => ['required', 'integer']] + ScheduleService::RULES,
            ScheduleService::MESSAGES,
        );

        return response()->json(['data' => $this->schedule->addExtra($data)->toApi()], 201);
    }

    public function update(Request $request, int $session): JsonResponse
    {
        $this->schedule->editable($session);
        $data = $request->validate(ScheduleService::RULES, ScheduleService::MESSAGES);

        return response()->json(['data' => $this->schedule->change($session, $data)->toApi()]);
    }

    public function cancel(Request $request, int $session): JsonResponse
    {
        $this->schedule->editable($session);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return response()->json(['data' => $this->schedule->cancel($session, $data['reason'] ?? null)->toApi()]);
    }

    public function restore(int $session): JsonResponse
    {
        return response()->json(['data' => $this->schedule->restore($session)->toApi()]);
    }

    public function weekly(Request $request, int $schedule): JsonResponse
    {
        $data = $request->validate(ScheduleService::WEEKLY_RULES, ScheduleService::MESSAGES);
        $result = $this->schedule->changeWeekly($schedule, $data);
        $s = $result['schedule'];

        return response()->json([
            'data' => [
                'id' => $s->id,
                'day_of_week' => $s->day_of_week,
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'hall' => $s->hall,
            ],
            'removed' => $result['removed'],
            'added' => $result['added'],
            'kept' => $result['kept'],
        ]);
    }
}
