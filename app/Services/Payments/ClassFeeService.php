<?php

namespace App\Services\Payments;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Student;
use App\Models\StudentTute;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Class fees (same idea as the old Nexora payment screen):
 *
 *   monthly category -> one payment a month, from the month the student
 *                       joined the class to the category's last month
 *                       (later months can be paid in advance)
 *   per class        -> one payment for each day the student came
 *   free card        -> nothing to pay
 *
 * A month / day is paid only once. With the tutor's "no attendance" rule a
 * past month with no attendance is not counted as unpaid. A tute can be
 * given with a month's payment.
 */
class ClassFeeService
{
    public const METHODS = [
        'cash' => 'Cash',
        'card' => 'Card',
        'bank_transfer' => 'Bank transfer',
        'online' => 'Online',
        'cheque' => 'Cheque',
    ];

    public function __construct(private ReceiptService $receipts) {}

    public static function tz(): string
    {
        return config('services.nexora.timezone', 'Asia/Colombo');
    }

    public static function monthKey(int $categoryId, string $month): string
    {
        return 'class_fee:'.$categoryId.':'.$month;
    }

    public static function dayKey(int $sessionId): string
    {
        return 'class_fee:s'.$sessionId;
    }

    /**
     * Everything the pay screen shows for a student.
     *
     * @return array<int, array<string, mixed>>
     */
    public function status(Student $student, ?CarbonImmutable $now = null): array
    {
        return $this->statusMany(collect([$student]), $now)[$student->id] ?? [];
    }

    /**
     * status() for many students with a few queries (reports, the phone's
     * offline copy): everything is loaded in chunks of 500 students, not
     * once per student.
     *
     * @param  \Illuminate\Support\Collection<int, Student>  $students
     * @return array<int, array<int, array<string, mixed>>> student id -> classes
     */
    public function statusMany(Collection $students, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::tz());
        $out = [];
        if ($students->isEmpty()) {
            return $out;
        }
        $tenant = Tenant::query()->find($students->first()->tenant_id);

        foreach ($students->chunk(500) as $chunk) {
            $ids = $chunk->pluck('id')->all();

            $enrollments = Enrollment::query()
                ->whereIn('student_id', $ids)
                ->where('enrollments.is_active', true)
                ->with('tutorClass:id,name', 'category.schedules', 'feeOption')
                ->orderBy('id')
                ->get()
                ->groupBy('student_id');

            $paid = ReceiptItem::query()
                ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
                ->whereNull('receipts.cancelled_at')
                ->whereIn('receipt_items.student_id', $ids)
                ->where('receipt_items.kind', ReceiptItem::CLASS_FEE)
                ->get(['receipt_items.student_id', 'receipt_items.item_key', 'receipts.receipt_no'])
                ->groupBy('student_id');

            $tutes = StudentTute::query()->whereIn('student_id', $ids)->get()->groupBy('student_id');

            // Days each student came: student -> category -> [session...]
            $came = Attendance::query()
                ->whereIn('attendances.student_id', $ids)
                ->join('class_sessions', 'class_sessions.id', '=', 'attendances.class_session_id')
                ->orderBy('class_sessions.date')
                ->get(['attendances.student_id', 'attendances.class_category_id', 'attendances.class_session_id', 'class_sessions.date', 'class_sessions.start_time'])
                ->groupBy('student_id');

            foreach ($ids as $id) {
                $out[$id] = $this->rows(
                    $enrollments->get($id, collect()),
                    $paid->get($id, collect())->pluck('receipt_no', 'item_key'),
                    $tutes->get($id, collect())->map(fn ($t) => $t->class_category_id.'|'.$t->month->format('Y-m'))->flip(),
                    $came->get($id, collect())->groupBy('class_category_id'),
                    $tenant,
                    $now,
                );
            }
        }

        return $out;
    }

    /** The classes of one student (data already loaded) */
    private function rows(Collection $enrollments, Collection $paid, Collection $tutes, Collection $came, ?Tenant $tenant, CarbonImmutable $now): array
    {
        $current = $now->format('Y-m');
        $out = [];
        foreach ($enrollments as $e) {
            $cat = $e->category;
            // The fee option's amount (kept with a free card for dues from before it)
            $amount = (float) ($e->feeOption?->amount ?? 0);
            $days = $came->get($e->class_category_id, collect());
            $row = [
                'enrollment_id' => $e->id,
                'class_id' => $e->tutor_class_id,
                'class_name' => $e->tutorClass?->name,
                'category_id' => $e->class_category_id,
                'category_name' => $cat?->name,
                'fee_type' => $cat?->fee_type === 'monthly' ? 'monthly' : 'per_class',
                'free_card' => (bool) $e->free_card,
                'fee_option_name' => $e->free_card ? null : $e->feeOption?->name,
                'amount' => $amount,
                'months' => [],
                'days' => [],
                'due' => 0,
                'due_total' => 0.0,
                'last_paid' => null,
            ];

            if ($row['fee_type'] === 'monthly') {
                foreach ($this->months($e, $now) as $month) {
                    $key = self::monthKey($e->class_category_id, $month);
                    $count = $days->filter(fn ($d) => substr((string) $d->date, 0, 7) === $month)->count();
                    $receipt = $paid->get($key);

                    $status = match (true) {
                        $e->freeOn($month) && $receipt === null => 'free',
                        $receipt !== null => 'paid',
                        $month > $current => 'advance',
                        $tenant?->payment_no_attendance && $count === 0 && $month < $current => 'no_attendance',
                        default => 'due',
                    };

                    $row['months'][] = [
                        'month' => $month,
                        'label' => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->format('F Y'),
                        'attendance' => $count,
                        'status' => $status,
                        'receipt_no' => $receipt,
                        'tute' => $tutes->has($e->class_category_id.'|'.$month),
                    ];
                    if ($status === 'due') {
                        $row['due']++;
                    }
                    if ($status === 'paid') {
                        $row['last_paid'] = end($row['months'])['label'];
                    }
                }
            } else {
                foreach ($days as $d) {
                    $receipt = $paid->get(self::dayKey((int) $d->class_session_id));
                    $date = CarbonImmutable::parse(substr((string) $d->date, 0, 10));
                    $free = $e->freeOn($date->toDateString()) && ! $receipt;
                    $row['days'][] = [
                        'session_id' => (int) $d->class_session_id,
                        'date' => $date->toDateString(),
                        'label' => $date->format('D j M Y'),
                        'status' => $free ? 'free' : ($receipt ? 'paid' : 'due'),
                        'receipt_no' => $receipt,
                    ];
                    if (! $free && ! $receipt) {
                        $row['due']++;
                    }
                    if ($receipt) {
                        $row['last_paid'] = $date->format('j M Y');
                    }
                }
            }

            $row['due_total'] = round($row['due'] * $amount, 2);
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Pay months / days. $items: [{enrollment_id, month: "2027-01"} | {enrollment_id, session_id}], tute: true
     */
    /**
     * $offlineNo: paid on a phone without internet (OFF-A7K2-0001). The money
     * was taken, so a month already paid is saved too and shows as a Duplicate.
     */
    public function pay(Student $student, array $items, string $method, ?string $reference, string $clientUuid, ?User $by = null, ?string $offlineNo = null, ?\Illuminate\Support\Carbon $paidAt = null): Receipt
    {
        $offline = $offlineNo !== null;
        if ($done = Receipt::query()->where('client_uuid', $clientUuid)->first()) {
            return $done->load('items', 'student');
        }
        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Tick at least one month or day.']);
        }
        if (! array_key_exists($method, self::METHODS)) {
            throw ValidationException::withMessages(['payment_method' => 'Choose how it was paid.']);
        }

        $status = collect($this->status($student))->keyBy('enrollment_id');
        $lines = [];
        $tutes = [];

        foreach ($items as $item) {
            $row = $status->get((int) ($item['enrollment_id'] ?? 0));
            if (! $row) {
                throw ValidationException::withMessages(['items' => 'This class is not one of '.$student->initial_name.'\'s classes.']);
            }
            $name = $row['class_name'].' · '.$row['category_name'];

            if ($row['fee_type'] === 'monthly') {
                $month = (string) ($item['month'] ?? '');
                $info = collect($row['months'])->firstWhere('month', $month);
                if (! $info) {
                    throw ValidationException::withMessages(['items' => $name.': '.($month ?: 'this month').' is not a month of this class for '.$student->initial_name.'.']);
                }
                if ($info['status'] === 'paid' && ! $offline) {
                    throw ValidationException::withMessages(['items' => $name.': '.$info['label'].' is already paid ('.$info['receipt_no'].').']);
                }
                if ($info['status'] === 'free') {
                    throw ValidationException::withMessages(['items' => $name.': '.$info['label'].' is a free card month: nothing to pay.']);
                }
                // "No attendance" months can still be paid: the app / web only warns
                $key = self::monthKey($row['category_id'], $month);
                $lines[$key] = $this->line($row, $key, $name.' · '.$info['label'], ['fee_month' => $month.'-01']);
                if (! empty($item['tute'])) {
                    $tutes[$key] = [$row['category_id'], $month.'-01'];
                }
            } else {
                $sessionId = (int) ($item['session_id'] ?? 0);
                $info = collect($row['days'])->firstWhere('session_id', $sessionId);
                if (! $info) {
                    throw ValidationException::withMessages(['items' => $name.': '.$student->initial_name.' did not come on that day.']);
                }
                if ($info['status'] === 'paid' && ! $offline) {
                    throw ValidationException::withMessages(['items' => $name.': '.$info['label'].' is already paid ('.$info['receipt_no'].').']);
                }
                if ($info['status'] === 'free') {
                    throw ValidationException::withMessages(['items' => $name.': '.$info['label'].' is a free card day: nothing to pay.']);
                }
                $key = self::dayKey($sessionId);
                $lines[$key] = $this->line($row, $key, $name.' · '.$info['label'], ['class_session_id' => $sessionId]);
            }
        }

        $receipt = $this->receipts->payClassFees($student, array_values($lines), $clientUuid, $by, $method, filled($reference) ? trim($reference) : null, $offlineNo, $paidAt);

        foreach ($tutes as [$categoryId, $month]) {
            StudentTute::query()->firstOrCreate(
                ['student_id' => $student->id, 'class_category_id' => $categoryId, 'month' => $month],
                ['receipt_id' => $receipt->id, 'given_by' => $by?->id],
            );
        }

        return $receipt;
    }

    /** Give a paid month's tute later */
    public function giveTute(Student $student, int $categoryId, string $month, ?User $by = null): void
    {
        $row = collect($this->status($student))->firstWhere('category_id', $categoryId);
        $info = $row ? collect($row['months'])->firstWhere('month', $month) : null;
        if (! $info) {
            throw ValidationException::withMessages(['tute' => 'This is not a month of the student\'s class.']);
        }

        StudentTute::query()->firstOrCreate(
            ['student_id' => $student->id, 'class_category_id' => $categoryId, 'month' => $month.'-01'],
            ['given_by' => $by?->id],
        );
    }

    /**
     * For the attendance screen: is this class day's fee paid?
     *
     * @return array{free: bool, paid: bool, label: string, amount: float}
     */
    public function feeFor(Enrollment $enrollment, ClassSession $session): array
    {
        $enrollment->loadMissing('feeOption', 'category');
        $amount = (float) ($enrollment->feeOption?->amount ?? 0);
        $monthly = $enrollment->category?->fee_type === 'monthly';
        if ($enrollment->freeOn($monthly ? $session->date->format('Y-m') : $session->date->toDateString())) {
            return ['free' => true, 'paid' => true, 'label' => 'Free card', 'amount' => 0.0];
        }

        $month = $session->date->format('Y-m');
        $key = $monthly ? self::monthKey($enrollment->class_category_id, $month) : self::dayKey($session->id);
        $paid = $this->paidItems($enrollment->student_id)->has($key);
        $label = $monthly
            ? $session->date->format('F').' fee '.($paid ? 'paid' : 'not paid')
            : 'Today\'s fee '.($paid ? 'paid' : 'not paid');

        return [
            'free' => false, 'paid' => $paid, 'label' => $label, 'amount' => $amount,
            'month' => $session->date->format('F'),
            'last_paid' => $this->lastPaid($enrollment->student_id, $enrollment->class_category_id, $monthly),
        ];
    }

    /** "December 2026" (monthly) or "12 Dec 2026" (per class day): the latest one paid */
    public function lastPaid(int $studentId, int $categoryId, bool $monthly): ?string
    {
        $q = ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->whereNull('receipts.cancelled_at')
            ->where('receipt_items.student_id', $studentId)
            ->where('receipt_items.kind', ReceiptItem::CLASS_FEE);

        if ($monthly) {
            $key = $q->where('receipt_items.item_key', 'like', 'class_fee:'.$categoryId.':%')->max('receipt_items.item_key');

            return $key ? CarbonImmutable::createFromFormat('!Y-m', substr($key, -7))->format('F Y') : null;
        }

        $date = $q->join('class_sessions', 'class_sessions.id', '=', 'receipt_items.class_session_id')
            ->where('class_sessions.class_category_id', $categoryId)
            ->max('class_sessions.date');

        return $date ? CarbonImmutable::parse(substr((string) $date, 0, 10))->format('j M Y') : null;
    }

    /** item_key -> receipt number, valid receipts only */
    private function paidItems(Student|int $student): Collection
    {
        return ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->whereNull('receipts.cancelled_at')
            ->where('receipt_items.student_id', $student instanceof Student ? $student->id : $student)
            ->where('receipt_items.kind', ReceiptItem::CLASS_FEE)
            ->pluck('receipts.receipt_no', 'receipt_items.item_key');
    }

    /** Months the student pays: joined month (not before the category starts) .. the category's last month */
    private function months(Enrollment $e, CarbonImmutable $now): array
    {
        $schedules = $e->category?->schedules ?? collect();
        if ($schedules->isEmpty()) {
            return [];
        }
        $start = CarbonImmutable::parse($schedules->min('start_month'))->startOfMonth();
        $end = CarbonImmutable::parse($schedules->max('end_month'))->startOfMonth();
        $joined = CarbonImmutable::parse($e->created_at)->setTimezone(self::tz())->startOfMonth();
        $from = $joined->gt($start) ? $joined : $start;

        $out = [];
        for ($m = $from; $m->lte($end) && count($out) < 36; $m = $m->addMonth()) {
            $out[] = $m->format('Y-m');
        }

        return $out;
    }

    private function line(array $row, string $key, string $description, array $extra): array
    {
        return [
            'kind' => ReceiptItem::CLASS_FEE,
            'admission_id' => null,
            'enrollment_id' => $row['enrollment_id'],
            'class_category_id' => $row['category_id'],
            'item_key' => $key,
            'description' => $description,
            'amount' => round((float) $row['amount'], 2),
        ] + $extra;
    }
}
