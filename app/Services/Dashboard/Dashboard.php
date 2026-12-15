<?php

namespace App\Services\Dashboard;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\TutorClass;
use App\Services\Payments\ReceiptService;

/** Tutor home: today's classes, numbers, money, who came but did not pay, birthdays. */
class Dashboard
{
    /** Everything the dashboard shows (web page and phone app) */
    public function data(): array
    {
        $receipts = app(ReceiptService::class);
        $today = ClassSession::today();

        $sessions = ClassSession::query()
            ->with(['tutorClass:id,name', 'category:id,name'])
            ->whereOnDay('date', $today)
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

        return [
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
                'inactive' => Student::query()->where('is_active', false)->count(),
                'today' => $sessions->where('status', '!=', ClassSession::CANCELLED)->count(),
                'present' => (int) $present->sum(),
            ],
            'unpaid' => count($receipts->unpaidAdmissions()),
        ] + $this->money() + $this->people();
    }

    /** This month's money, today's money, the last 6 months, latest receipts */
    private function money(): array
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $now = \Carbon\CarbonImmutable::now($tz);
        $income = fn (\Carbon\CarbonImmutable $from, \Carbon\CarbonImmutable $to) => (float) \App\Models\Receipt::query()
            ->whereNull('cancelled_at')->where('paid_at', '>=', $from->utc())->where('paid_at', '<', $to->utc())->sum('total');
        $spent = fn (\Carbon\CarbonImmutable $from, \Carbon\CarbonImmutable $to) => (float) \App\Models\Expense::query()
            ->whereOnDay('date', '>=', $from->toDateString())->whereOnDay('date', '<', $to->toDateString())->sum('amount');

        $month = $now->startOfMonth();
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $m = $month->subMonths($i);
            $months[] = ['label' => $m->format('M'), 'income' => $income($m, $m->addMonth()), 'expenses' => $spent($m, $m->addMonth())];
        }

        // Class fees this month (by type of item)
        $classFees = (float) \App\Models\ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->whereNull('receipts.cancelled_at')
            ->where('receipt_items.kind', \App\Models\ReceiptItem::CLASS_FEE)
            ->where('receipts.paid_at', '>=', $month->utc())
            ->sum('receipt_items.amount');

        return [
            'money' => [
                'today' => $income($now->startOfDay(), $now->startOfDay()->addDay()),
                'month' => end($months)['income'],
                'expenses' => end($months)['expenses'],
                'profit' => end($months)['income'] - end($months)['expenses'],
                'class_fees' => $classFees,
                'month_label' => $now->format('F'),
            ],
            'months' => $months,
            'latest' => \App\Models\Receipt::query()->with('student:id,initial_name', 'items:id,receipt_id,kind')
                ->latest('paid_at')->latest('id')->limit(6)->get(),
        ];
    }

    /** Attendance this month, who came but has not paid this month, birthdays */
    private function people(): array
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $now = \Carbon\CarbonImmutable::now($tz);
        $attendance = app(\App\Services\Reports\Reports::class)->dailyAttendance($now->startOfMonth()->startOfDay(), $now->startOfDay());

        // Came this month to a monthly class, and this month's fee is not paid
        $came = Attendance::query()
            ->join('class_sessions', 'class_sessions.id', '=', 'attendances.class_session_id')
            ->join('class_categories', 'class_categories.id', '=', 'attendances.class_category_id')
            ->join('enrollments', 'enrollments.id', '=', 'attendances.enrollment_id')
            ->where('class_categories.fee_type', 'monthly')
            ->where('enrollments.free_card', false)
            ->whereOnDay('class_sessions.date', '>=', $now->startOfMonth()->toDateString())
            ->select('attendances.student_id', 'attendances.class_category_id')
            ->distinct()
            ->get();
        $paid = \App\Models\ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->whereNull('receipts.cancelled_at')
            ->where('receipt_items.kind', \App\Models\ReceiptItem::CLASS_FEE)
            ->whereOnDay('receipt_items.fee_month', $now->startOfMonth()->toDateString())
            ->get(['receipt_items.student_id', 'receipt_items.class_category_id'])
            ->map(fn ($r) => $r->student_id.'|'.$r->class_category_id)->flip();
        $notPaid = $came->reject(fn ($r) => $paid->has($r->student_id.'|'.$r->class_category_id));
        $notPaidStudents = Student::query()->whereIn('id', $notPaid->pluck('student_id')->unique())->orderBy('initial_name')->limit(6)->get(['id', 'initial_name', 'card_number']);

        $birthdays = Student::query()->where('is_active', true)
            ->whereMonth('birthday', $now->month)->whereDay('birthday', $now->day)
            ->orderBy('initial_name')->get(['id', 'initial_name', 'birthday', 'card_number']);

        return [
            'attendance' => $attendance,
            'feeDue' => ['count' => $notPaid->count(), 'students' => $notPaidStudents, 'people' => $notPaid->pluck('student_id')->unique()->count()],
            'birthdays' => $birthdays,
        ];
    }
}
