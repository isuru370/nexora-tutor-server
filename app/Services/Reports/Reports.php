<?php

namespace App\Services\Reports;

use App\Models\Attendance;
use App\Models\ClassCategory;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Tenant;
use App\Services\Payments\ClassFeeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reports (Sri Lanka time):
 *   classMonth       one category, one month: who came each day + that month's fee
 *   monthlyIncome    money received in a month: by type, class, payment method, day
 *   dailyIncome      money received each day of a date range
 *   dailyAttendance  each class day of a date range: came / absent
 */
class Reports
{
    public const TYPES = ['admission' => 'Admission', 'class_fee' => 'Class fee', 'card_replace' => 'Card replace'];

    public static function tz(): string
    {
        return config('services.nexora.timezone', 'Asia/Colombo');
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz())->startOfDay();
    }

    /** A class day counts only once it has ended (today's later classes are not "absent" yet) */
    public static function ended(ClassSession $s): bool
    {
        $now = CarbonImmutable::now(self::tz());
        $day = $s->date->toDateString();

        return $day < $now->toDateString()
            || ($day === $now->toDateString() && substr((string) $s->end_time, 0, 5) <= $now->format('H:i'));
    }

    // ------------------------------------------------------------------
    // Monthly class attendance + fee (one category)
    // ------------------------------------------------------------------

    public function classMonth(int $categoryId, string $month): array
    {
        $category = ClassCategory::query()->with('tutorClass')->findOrFail($categoryId);

        return $this->classMonthMany(collect([$category]), $month)[$category->id];
    }

    /**
     * classMonth() for many class categories with a few queries (the class
     * summary): days, students, attendance and fees are loaded for all of
     * them together.
     *
     * @return array<int, array<string, mixed>> category id -> sheet
     */
    public function classMonthMany(Collection $categories, string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', self::tz())->startOfDay();
        $end = $start->endOfMonth();
        $last = min($end->toDateString(), self::today()->toDateString());
        $out = [];
        if ($categories->isEmpty()) {
            return $out;
        }
        $tenant = Tenant::query()->find($categories->first()->tenant_id);

        foreach ($categories->chunk(200) as $chunk) {
            $ids = $chunk->pluck('id')->all();

            // Class days held (not cancelled, not in the future)
            $allDays = ClassSession::query()
                ->whereIn('class_category_id', $ids)
                ->where('status', '!=', ClassSession::CANCELLED)
                ->whereOnDay('date', '>=', $start->toDateString())->whereOnDay('date', '<=', $last)
                ->orderBy('date')->orderBy('start_time')
                ->get()
                ->filter(fn (ClassSession $s) => self::ended($s))
                ->groupBy('class_category_id');
            $dayIds = $allDays->flatten()->pluck('id');

            $allEnrollments = Enrollment::query()
                ->whereIn('class_category_id', $ids)
                ->where('enrollments.is_active', true)
                ->where('created_at', '<=', $end->utc())
                ->with('student:id,initial_name,card_number,is_active,inactive_at', 'feeOption')
                ->get()
                ->groupBy('class_category_id');

            $came = $dayIds->chunk(1000)->flatMap(fn ($part) => Attendance::query()
                ->whereIn('class_session_id', $part)
                ->get(['student_id', 'class_session_id'])
                ->map(fn ($a) => $a->student_id.'|'.$a->class_session_id))
                ->flip();

            // Fee items: the month (monthly) or the class days (per class)
            $allItems = ReceiptItem::query()
                ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
                ->whereNull('receipts.cancelled_at')
                ->where('receipt_items.kind', ReceiptItem::CLASS_FEE)
                ->whereIn('receipt_items.class_category_id', $ids)
                ->where(fn ($q) => $q->whereOnDay('receipt_items.fee_month', $start->toDateString())
                    ->orWhereIn('receipt_items.class_session_id', $dayIds->all() ?: [0]))
                ->get(['receipt_items.class_category_id', 'receipt_items.fee_month', 'receipt_items.class_session_id', 'receipt_items.student_id', 'receipt_items.amount', 'receipt_items.institute_amount', 'receipts.paid_at'])
                ->groupBy('class_category_id');

            foreach ($chunk as $category) {
                $monthly = $category->fee_type === 'monthly';
                $days = $allDays->get($category->id, collect())->values();
                $enrollments = $allEnrollments->get($category->id, collect())
                    // inactive since before this month: not in this month's sheet
                    ->filter(fn ($e) => $e->student && ($e->student->is_active || ! $e->student->inactive_at || $e->student->inactive_at->gte($start)))
                    ->sortBy(fn ($e) => $e->student->card_number)
                    ->values();
                $items = $allItems->get($category->id, collect())
                    ->filter(fn ($i) => $monthly ? $i->fee_month !== null : $i->class_session_id !== null)
                    ->groupBy('student_id');

                $out[$category->id] = $this->sheet($category, $month, $start, $monthly, $tenant, $days, $enrollments, $came, $items);
            }
        }

        return $out;
    }

    private function sheet(ClassCategory $category, string $month, CarbonImmutable $start, bool $monthly, ?Tenant $tenant, Collection $days, Collection $enrollments, Collection $came, Collection $items): array
    {
        $rows = [];
        foreach ($enrollments as $e) {
            $joined = CarbonImmutable::parse($e->created_at)->setTimezone(self::tz())->toDateString();
            $marks = [];
            $in = $present = 0;
            foreach ($days as $d) {
                if ($d->date->toDateString() < $joined) {
                    $marks[] = null;            // not in the class that day
                    continue;
                }
                $in++;
                $yes = $came->has($e->student_id.'|'.$d->id);
                $present += $yes ? 1 : 0;
                $marks[] = $yes;
            }

            $paid = $items->get($e->student_id, collect());
            $amount = (float) $paid->sum('amount');
            $lastPaid = $paid->max('paid_at');
            $fee = (float) ($e->feeOption?->amount ?? 0);

            $status = match (true) {
                $monthly ? $e->freeOn($month) && $paid->isEmpty() : (bool) $e->free_card => 'free',
                $monthly && $paid->isNotEmpty() => 'paid',
                ! $monthly && $present > 0 && $paid->count() >= $present => 'paid',
                ! $monthly && $paid->isNotEmpty() => 'part',
                $present === 0 && ($tenant?->payment_no_attendance || ! $monthly) => 'no_attendance',
                $fee <= 0 => 'no_fee',
                default => 'unpaid',
            };

            $rows[] = [
                'student_id' => $e->student_id,
                'card' => $e->student->card_number,
                'name' => $e->student->initial_name.($joined > $start->toDateString() ? ' (new)' : ''),
                'student_name' => $e->student->initial_name,
                'new' => $joined > $start->toDateString(),
                'marks' => $marks,
                'came' => $present,
                'absent' => $in - $present,
                'percent' => $in > 0 ? round($present / $in * 100, 1) : 0.0,
                'status' => $status,
                'paid' => $amount,
                'institute' => round((float) $paid->sum('institute_amount'), 2),
                'paid_on' => $lastPaid ? CarbonImmutable::parse($lastPaid, 'UTC')->setTimezone(self::tz())->format('d M') : null,
                'alert' => $present > 0 && in_array($status, ['unpaid', 'part'], true),
            ];
        }

        $rows = collect($rows);
        $totalIn = $rows->sum(fn ($r) => $r['came'] + $r['absent']);

        return [
            'category' => $category,
            'class' => $category->tutorClass,
            'month' => $month,
            'month_label' => $start->format('F Y'),
            'monthly' => $monthly,
            'days' => $days,
            'rows' => $rows,
            'per_day' => $days->map(fn ($d) => $rows->filter(fn ($r) => $came->has($r['student_id'].'|'.$d->id))->count())->values(),
            'came' => $rows->sum('came'),
            'absent' => $rows->sum('absent'),
            'percent' => $totalIn > 0 ? round($rows->sum('came') / $totalIn * 100, 1) : 0.0,
            'counts' => $rows->countBy('status'),
            'alerts' => $rows->where('alert', true)->count(),
            'collected' => (float) $rows->sum('paid'),
            // The institute's share (classes held at an institute), and the tutor's
            'tutor_percent' => (float) ($category->tutorClass->tutor_percent ?? 100),
            'institute' => round((float) $rows->sum('institute'), 2),
            'tutor_share' => round((float) $rows->sum('paid') - (float) $rows->sum('institute'), 2),
            'enrollments' => $enrollments,
        ];
    }

    // ------------------------------------------------------------------
    // Income
    // ------------------------------------------------------------------

    /** Valid receipts paid between two local dates (inclusive) */
    private function receipts(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return Receipt::query()
            ->with('items')
            ->whereNull('cancelled_at')
            ->where('paid_at', '>=', $from->startOfDay()->utc())
            ->where('paid_at', '<', $to->addDay()->startOfDay()->utc())
            ->orderBy('paid_at')
            ->get();
    }

    /** One row a day: receipts, admission, class fee, card replace, total */
    public function dailyIncome(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $receipts = $this->receipts($from, $to);
        $byDay = $receipts->groupBy(fn ($r) => $r->paid_at->setTimezone(self::tz())->toDateString());
        $spent = Expense::query()->whereOnDay('date', '>=', $from->toDateString())->whereOnDay('date', '<=', $to->toDateString())
            ->selectRaw('date, sum(amount) as total')->groupBy('date')->get()
            ->mapWithKeys(fn ($e) => [substr((string) $e->getRawOriginal('date'), 0, 10) => (float) $e->total]);

        $rows = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $list = $byDay->get($d->toDateString(), collect());
            $items = $list->flatMap->items;
            $row = ['date' => $d, 'receipts' => $list->count()];
            foreach (array_keys(self::TYPES) as $kind) {
                $row[$kind] = (float) $items->where('kind', $kind)->sum('amount');
            }
            $row['total'] = (float) $list->sum('total');
            // Kept by the institute (classes at an institute); the rest is the tutor's
            $row['institute'] = round((float) $items->sum('institute_amount'), 2);
            $row['tutor'] = round($row['total'] - $row['institute'], 2);
            $row['expenses'] = (float) ($spent[$d->toDateString()] ?? 0);
            $row['net'] = round($row['tutor'] - $row['expenses'], 2);
            $rows[] = $row;
        }

        $rows = collect($rows);

        return [
            'rows' => $rows,
            'totals' => collect(array_keys(self::TYPES))->mapWithKeys(fn ($k) => [$k => (float) $rows->sum($k)])
                ->put('receipts', $rows->sum('receipts'))->put('total', (float) $rows->sum('total'))
                ->put('institute', round((float) $rows->sum('institute'), 2))->put('tutor', round((float) $rows->sum('tutor'), 2))
                ->put('expenses', (float) $rows->sum('expenses'))->put('net', round((float) $rows->sum('tutor') - (float) $rows->sum('expenses'), 2))->all(),
            'cancelled' => Receipt::query()->whereNotNull('cancelled_at')
                ->where('paid_at', '>=', $from->startOfDay()->utc())->where('paid_at', '<', $to->addDay()->startOfDay()->utc())->count(),
        ];
    }

    /** A month: the days, plus by class and by payment method */
    public function monthlyIncome(string $month): array
    {
        $from = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', self::tz())->startOfDay();
        $to = $from->endOfMonth()->startOfDay();
        $daily = $this->dailyIncome($from, $to);
        $receipts = $this->receipts($from, $to);

        $classFees = ReceiptItem::query()
            ->whereIn('receipt_id', $receipts->pluck('id'))
            ->where('kind', ReceiptItem::CLASS_FEE)
            ->with('receipt:id')
            ->get(['class_category_id', 'amount', 'institute_amount', 'receipt_id']);
        $categories = ClassCategory::query()->with('tutorClass:id,name,tutor_percent')
            ->whereIn('id', $classFees->pluck('class_category_id')->filter()->unique())->get()->keyBy('id');

        $byClass = $classFees->groupBy('class_category_id')->map(fn ($items, $id) => [
            'name' => ($categories[$id]->tutorClass->name ?? 'Class').' · '.($categories[$id]->name ?? ''),
            'payments' => $items->count(),
            'total' => (float) $items->sum('amount'),
            'institute' => round((float) $items->sum('institute_amount'), 2),
            'tutor' => round((float) $items->sum('amount') - (float) $items->sum('institute_amount'), 2),
            'tutor_percent' => (float) ($categories[$id]->tutorClass->tutor_percent ?? 100),
        ])->sortByDesc('total')->values();

        $byMethod = $receipts->groupBy(fn ($r) => $r->payment_method ?: 'cash')
            ->map(fn ($list, $m) => ['name' => ClassFeeService::METHODS[$m] ?? $m, 'receipts' => $list->count(), 'total' => (float) $list->sum('total')])
            ->sortByDesc('total')->values();

        $expenses = Expense::query()->whereOnDay('date', '>=', $from->toDateString())->whereOnDay('date', '<=', $to->toDateString())->get()
            ->groupBy('category')->map(fn ($list, $name) => ['name' => $name, 'count' => $list->count(), 'total' => (float) $list->sum('amount')])
            ->sortByDesc('total')->values();

        return $daily + ['by_class' => $byClass, 'by_method' => $byMethod, 'by_expense' => $expenses, 'month_label' => $from->format('F Y')];
    }

    // ------------------------------------------------------------------
    // Daily attendance (date range)
    // ------------------------------------------------------------------

    public function dailyAttendance(CarbonImmutable $from, CarbonImmutable $to, ?int $classId = null): array
    {
        $last = min($to->toDateString(), self::today()->toDateString());

        $days = ClassSession::query()
            ->with('tutorClass:id,name', 'category:id,name')
            ->whereOnDay('date', '>=', $from->toDateString())->whereOnDay('date', '<=', $last)
            ->when($classId, fn ($q) => $q->where('tutor_class_id', $classId))
            ->orderBy('date')->orderBy('start_time')
            ->get()
            ->filter(fn (ClassSession $s) => self::ended($s))
            ->values();

        $present = Attendance::query()->whereIn('class_session_id', $days->pluck('id'))
            ->selectRaw('class_session_id, count(*) as total')->groupBy('class_session_id')->pluck('total', 'class_session_id');

        $enrollments = Enrollment::query()->where('enrollments.is_active', true)
            ->whereIn('class_category_id', $days->pluck('class_category_id')->unique())
            ->get(['class_category_id', 'created_at'])
            ->groupBy('class_category_id');

        $rows = $days->map(function (ClassSession $s) use ($present, $enrollments) {
            $endOfDay = CarbonImmutable::parse($s->date->toDateString(), self::tz())->endOfDay()->utc();
            $inClass = $enrollments->get($s->class_category_id, collect())->filter(fn ($e) => $e->created_at->lte($endOfDay))->count();
            $came = (int) ($present[$s->id] ?? 0);
            $cancelled = $s->status === ClassSession::CANCELLED;

            return [
                'session' => $s,
                'in_class' => $inClass,
                'came' => $came,
                'absent' => $cancelled ? 0 : max(0, $inClass - $came),
                'percent' => ! $cancelled && $inClass > 0 ? round($came / $inClass * 100, 1) : null,
                'cancelled' => $cancelled,
            ];
        });

        $held = $rows->where('cancelled', false);
        $in = $held->sum('in_class');

        return [
            'rows' => $rows,
            'held' => $held->count(),
            'cancelled' => $rows->where('cancelled', true)->count(),
            'came' => $held->sum('came'),
            'absent' => $held->sum('absent'),
            'percent' => $in > 0 ? round($held->sum('came') / $in * 100, 1) : 0.0,
        ];
    }

    // ------------------------------------------------------------------
    // Fee dues: everyone who owes class fees up to this month
    // ------------------------------------------------------------------

    public function feeDues(?int $classId = null): array
    {
        $fees = app(ClassFeeService::class);
        $students = \App\Models\Student::query()
            ->where('is_active', true)
            ->whereHas('enrollments', fn ($q) => $q->where('is_active', true)
                ->when($classId, fn ($w) => $w->where('tutor_class_id', $classId)))
            ->orderBy('initial_name')
            ->get();

        $rows = [];
        $all = $fees->statusMany($students);
        foreach ($students as $student) {
            foreach ($all[$student->id] ?? [] as $c) {
                if ($c['due'] === 0 || ($classId && $c['class_id'] !== $classId)) {
                    continue;
                }
                $due = $c['fee_type'] === 'monthly'
                    ? collect($c['months'])->where('status', 'due')->map(fn ($m) => CarbonImmutable::createFromFormat('Y-m-d', $m['month'].'-01')->format('M Y'))
                    : collect($c['days'])->where('status', 'due')->map(fn ($d) => CarbonImmutable::parse($d['date'])->format('j M'));
                $rows[] = [
                    'student' => $student,
                    'class' => $c['class_name'].' · '.$c['category_name'],
                    'per_class' => $c['fee_type'] !== 'monthly',
                    'items' => $due->values()->all(),
                    'count' => $c['due'],
                    'amount' => (float) $c['due_total'],
                ];
            }
        }

        $rows = collect($rows)->sortByDesc('amount')->values();

        return [
            'rows' => $rows,
            'students' => $rows->pluck('student.id')->unique()->count(),
            'total' => (float) $rows->sum('amount'),
        ];
    }

    // ------------------------------------------------------------------
    // Class summary: one month, every class category
    // ------------------------------------------------------------------

    public function classSummary(string $month): array
    {
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', self::tz())->startOfDay();
        $end = $start->endOfMonth();

        $categories = ClassCategory::query()->with('tutorClass:id,name,tutor_percent')->get()
            ->sortBy(fn ($c) => ($c->tutorClass->name ?? '').' '.$c->name)->values();
        $sheets = $this->classMonthMany($categories, $month);

        $rows = $categories
            ->map(function (ClassCategory $cat) use ($sheets) {
                $data = $sheets[$cat->id];
                $rows = $data['rows'];

                $enrollments = $data['enrollments'];
                $payers = $enrollments->where('free_card', false);

                // Expected: monthly = every paying student's fee (not "no attendance");
                // per class = every day a paying student came
                $expected = $data['monthly']
                    ? (float) $payers->filter(fn ($e) => ($rows->firstWhere('student_id', $e->student_id)['status'] ?? '') !== 'no_attendance')
                        ->sum(fn ($e) => (float) ($e->feeOption?->amount ?? 0))
                    : (float) $payers->sum(fn ($e) => ($rows->firstWhere('student_id', $e->student_id)['came'] ?? 0) * (float) ($e->feeOption?->amount ?? 0));

                return [
                    'category' => $cat,
                    'name' => ($cat->tutorClass->name ?? '').' · '.$cat->name,
                    'monthly' => $data['monthly'],
                    'students' => $enrollments->count(),
                    'free' => $enrollments->where('free_card', true)->count(),
                    'days' => $data['days']->count(),
                    'percent' => $data['percent'],
                    'paid' => $data['counts']['paid'] ?? 0,
                    'expected' => $expected,
                    'collected' => $data['collected'],
                    'institute' => (float) ($data['institute'] ?? 0),
                    'tutor_percent' => (float) ($cat->tutorClass->tutor_percent ?? 100),
                    'due' => max(0, $expected - $data['collected']),
                ];
            })->values();

        return [
            'rows' => $rows,
            'students' => $rows->sum('students'),
            'expected' => (float) $rows->sum('expected'),
            'collected' => (float) $rows->sum('collected'),
            'due' => (float) $rows->sum('due'),
            'percent' => $rows->where('days', '>', 0)->avg('percent') ?? 0.0,
            'month_label' => $start->format('F Y'),
        ];
    }

    // ------------------------------------------------------------------
    // Students by class
    // ------------------------------------------------------------------

    public function studentsByClass(?int $classId = null): Collection
    {
        return Enrollment::query()
            ->where('enrollments.is_active', true)
            ->when($classId, fn ($q) => $q->where('tutor_class_id', $classId))
            ->with('student.grade', 'feeOption', 'tutorClass:id,name', 'category:id,name')
            ->get()
            ->filter(fn ($e) => $e->student && $e->student->is_active)
            ->groupBy('class_category_id')
            ->map(fn ($list) => [
                'name' => $list->first()->tutorClass?->name.' · '.$list->first()->category?->name,
                'students' => $list->sortBy(fn ($e) => $e->student->initial_name)->values(),
            ])
            ->sortBy('name')
            ->values();
    }
}
