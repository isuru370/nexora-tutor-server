<?php

namespace App\Services\Reports;

use App\Models\ReceiptItem;
use App\Services\Payments\ReceiptService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Admissions by month (Sri Lanka time):
 *   paid    - admissions paid in the month (valid receipts), with the total
 *   unpaid  - students who joined in the month and have not paid yet
 * month = null: every month.
 */
class AdmissionReport
{
    public function __construct(private ReceiptService $receipts) {}

    /** "2026-12" -> [start, end] in UTC, or null for every month */
    public static function range(?string $month): ?array
    {
        if (! $month || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return null;
        }
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $month.'-01 00:00:00', self::tz());

        return [$start->utc(), $start->addMonth()->utc()];
    }

    public static function tz(): string
    {
        return config('services.nexora.timezone', 'Asia/Colombo');
    }

    /** @return Collection<int, array{date: CarbonImmutable, receipt_no: string, offline_no: ?string, student: string, card: string, admission: string, amount: float}> */
    public function paid(?string $month, string $search = ''): Collection
    {
        $range = self::range($month);

        return ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->join('students', 'students.id', '=', 'receipt_items.student_id')
            ->where('receipt_items.kind', ReceiptItem::ADMISSION)
            ->whereNull('receipts.cancelled_at')
            ->when($range, fn ($q) => $q->where('receipts.paid_at', '>=', $range[0])->where('receipts.paid_at', '<', $range[1]))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('students.initial_name', 'like', '%'.$search.'%')
                ->orWhere('students.card_number', 'like', '%'.strtoupper($search).'%')
                ->orWhere('receipts.receipt_no', 'like', '%'.strtoupper($search).'%')))
            ->orderByDesc('receipts.paid_at')
            ->orderByDesc('receipts.id')
            ->get([
                'receipts.id as receipt_id', 'receipts.paid_at', 'receipts.receipt_no', 'receipts.offline_receipt_no',
                'students.id as student_id', 'students.initial_name', 'students.card_number',
                'receipt_items.description', 'receipt_items.amount',
            ])
            ->map(fn ($r) => [
                'receipt_id' => (int) $r->receipt_id,
                'student_id' => (int) $r->student_id,
                'date' => CarbonImmutable::parse($r->paid_at, 'UTC')->setTimezone(self::tz()),
                'receipt_no' => $r->receipt_no,
                'offline_no' => $r->offline_receipt_no,
                'student' => $r->initial_name,
                'card' => $r->card_number,
                'admission' => $r->description,
                'amount' => (float) $r->amount,
            ]);
    }

    /** Students who joined in the month and have not paid */
    public function unpaid(?string $month, string $search = ''): array
    {
        $range = self::range($month);
        $rows = $this->receipts->unpaidAdmissions($search, 1000);

        if (! $range) {
            return $rows;
        }

        return array_values(array_filter($rows, fn ($row) => $row['student']->created_at
            && $row['student']->created_at->gte($range[0]) && $row['student']->created_at->lt($range[1])));
    }

    /** Months that have a receipt or a new student, newest first (for the dropdown) */
    public static function months(): array
    {
        $now = CarbonImmutable::now(self::tz())->startOfMonth();
        $out = [];
        for ($i = 0; $i < 24; $i++) {
            $m = $now->subMonths($i);
            $out[$m->format('Y-m')] = $m->format('F Y');
        }

        return $out;
    }
}
