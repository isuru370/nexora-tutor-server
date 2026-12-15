<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\Student;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use App\Services\Attendance\ScanProblem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 *   POST /api/v1/attendance/scan   {card}  -> student + today's classes (open? already marked?)
 *   POST /api/v1/attendance        {client_uuid, student_id | student_client_uuid,
 *                                   class_session_id | (class_category_id + date),
 *                                   method: qr|manual, marked_at?, offline?}
 */
class AttendanceController extends Controller
{
    public function __construct(protected AttendanceService $attendance)
    {
    }

    public function scan(Request $request): JsonResponse
    {
        $request->validate(['card' => ['required', 'string', 'max:200']], ['card.required' => 'Scan or type the card.']);

        try {
            $result = $this->attendance->scan($request->input('card'));
        } catch (ScanProblem $p) {
            // The app shows a screen for the reason (register / add to class / no class today)
            return response()->json([
                'message' => $p->getMessage(),
                'errors' => $p->errors(),
                'reason' => $p->reason,
                'student' => $p->student ? (new StudentResource($p->student->loadMissing('grade')))->resolve($request) : null,
                'next_class' => $p->next,
            ], 422);
        }

        return response()->json([
            'reason' => 'ok',
            'student' => (new StudentResource($result['student']))->resolve($request),
            'classes' => $result['classes'],
            'reactivated' => $result['reactivated'] ?? false,   // was inactive, turned on by this scan
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'student_id' => ['nullable', 'integer', 'required_without:student_client_uuid'],
            'student_client_uuid' => ['nullable', 'uuid'],
            'class_session_id' => ['nullable', 'integer', 'required_without:class_category_id'],
            'class_category_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', 'in:qr,manual'],
            'marked_at' => ['nullable', 'date'],
            'offline' => ['nullable', 'boolean'],
        ]);

        $student = isset($data['student_id'])
            ? Student::query()->findOrFail($data['student_id'])
            : Student::query()->where('client_uuid', $data['student_client_uuid'])->firstOrFail();

        $result = $this->attendance->mark(
            $data['client_uuid'],
            $student,
            $data['class_session_id'] ?? null,
            $data['class_category_id'] ?? null,
            $data['date'] ?? null,
            $data['method'] ?? 'qr',
            isset($data['marked_at']) ? CarbonImmutable::parse($data['marked_at']) : null,
            (bool) ($data['offline'] ?? false),
            $request->user(),
        );

        $created = ! $result['already_marked'] && $result['attendance']->wasRecentlyCreated;

        return response()->json(
            ['data' => $this->attendance->toApi($result['attendance'], $result['already_marked'], $result['month_count'])],
            $created ? 201 : 200,
        );
    }
}
