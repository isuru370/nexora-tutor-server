<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\TutorClass;
use App\Services\Payments\ReceiptService;
use Illuminate\View\View;

/** Tutor home: today's classes, numbers, quick buttons. */
class DashboardController extends Controller
{
    public function __invoke(ReceiptService $receipts): View
    {
        $today = ClassSession::today();

        $sessions = ClassSession::query()
            ->with(['tutorClass:id,name', 'category:id,name'])
            ->whereDate('date', $today)
            ->orderBy('start_time')
            ->get();

        // Present / in class, per class day
        $present = Attendance::query()
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->selectRaw('class_session_id, count(*) as total')
            ->groupBy('class_session_id')
            ->pluck('total', 'class_session_id');

        $enrolled = Enrollment::query()
            ->where('enrollments.is_active', true)
            ->whereIn('class_category_id', $sessions->pluck('class_category_id')->unique())
            ->selectRaw('class_category_id, count(*) as total')
            ->groupBy('class_category_id')
            ->pluck('total', 'class_category_id');

        $now = now(config('services.nexora.timezone', 'Asia/Colombo'))->format('H:i');

        return view('dashboard.index', [
            'sessions' => $sessions->map(fn (ClassSession $s) => [
                'session' => $s,
                'present' => (int) ($present[$s->id] ?? 0),
                'enrolled' => (int) ($enrolled[$s->class_category_id] ?? 0),
                'state' => match (true) {
                    $s->status === ClassSession::CANCELLED => 'cancelled',
                    substr((string) $s->end_time, 0, 5) < $now => 'done',
                    substr((string) $s->start_time, 0, 5) <= $now => 'live',
                    default => 'later',
                },
            ]),
            'stats' => [
                'classes' => TutorClass::query()->count(),
                'students' => Student::query()->where('is_active', true)->count(),
                'today' => $sessions->where('status', '!=', ClassSession::CANCELLED)->count(),
                'present' => (int) $present->sum(),
            ],
            'unpaid' => count($receipts->unpaidAdmissions()),
        ]);
    }
}
