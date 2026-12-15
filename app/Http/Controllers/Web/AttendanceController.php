<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentResource;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Student;
use App\Services\Attendance\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Web attendance: laptop camera or a USB QR scanner (it types the card + Enter).
 * Same AttendanceService as the app (time window, already marked, SMS).
 */
class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    public function index(): View
    {
        return view('attendance.index', ['recent' => $this->recent()]);
    }

    /** POST /attendance/scan {card} -> student + today's classes */
    public function scan(Request $request): JsonResponse
    {
        $request->validate(['card' => ['required', 'string', 'max:200']], ['card.required' => 'Scan or type the card.']);
        $result = $this->attendance->scan($request->input('card'));

        return response()->json([
            'student' => (new StudentResource($result['student']))->resolve($request)
                + ['photo' => $result['student']->hasPhoto() ? route('students.photo', $result['student']->id).'?v='.$result['student']->photo_updated_at->timestamp : null],
            'classes' => $result['classes'],
            'reactivated' => $result['reactivated'] ?? false,   // was inactive, turned on by this scan
        ]);
    }

    /** POST /attendance {student_id, class_session_id} */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'class_session_id' => ['required', 'integer'],
        ]);

        $student = Student::query()->findOrFail($data['student_id']);
        $result = $this->attendance->mark(
            (string) Str::uuid(), $student, (int) $data['class_session_id'], null, null, 'qr', null, false, $request->user(),
        );

        return response()->json([
            'data' => $this->attendance->toApi($result['attendance'], $result['already_marked'], $result['month_count']),
            'recent' => $this->recent(),
        ]);
    }

    /** Today's marks, newest first */
    private function recent(): array
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $sessionIds = ClassSession::query()->whereOnDay('date', ClassSession::today())->pluck('id');

        return Attendance::query()
            ->whereIn('class_session_id', $sessionIds)
            ->with('student:id,initial_name,card_number', 'session.tutorClass:id,name', 'session.category:id,name')
            ->latest('marked_at')
            ->limit(30)
            ->get()
            ->map(fn (Attendance $a) => [
                'id' => $a->id,
                'name' => $a->student?->initial_name,
                'card' => $a->student?->card_number,
                'class' => trim(($a->session?->tutorClass?->name ?? '').' · '.($a->session?->category?->name ?? ''), ' ·'),
                'time' => $a->marked_at?->setTimezone($tz)->format('g:i A'),
            ])
            ->all();
    }
}
