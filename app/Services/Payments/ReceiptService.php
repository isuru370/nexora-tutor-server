<?php

namespace App\Services\Payments;

use App\Models\Admission;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sms\SmsService;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments and receipts (inside the tutor's tenant).
 *
 *  - Every payment gets the next number of this tutor: RCE-00001, RCE-00002 ...
 *  - A payment made offline on the phone keeps its phone number too
 *    (offline_receipt_no, e.g. OFF-A7K2-0001).
 *  - The same request twice (client_uuid) gives the same receipt.
 *  - Cancel keeps the receipt (and its number) but it is no longer income.
 *  - Duplicate: the same student paid the same thing (item_key) on another
 *    receipt that is not cancelled.
 */
class ReceiptService
{
    public const PREFIX = 'RCE-';

    public const DIGITS = 5;

    public const OFFLINE_PATTERN = '/^OFF-[A-Z0-9]{4}-\d{4,6}$/';

    /**
     * Pay admissions for a student.
     *
     * @param  array<int, array{admission_id: int, amount?: float|null}>  $items
     */
    public function payAdmissions(
        Student $student,
        array $items,
        string $clientUuid,
        ?User $by = null,
        ?string $offlineNo = null,
        ?Carbon $paidAt = null,
    ): Receipt {
        if ($existing = Receipt::query()->where('client_uuid', $clientUuid)->first()) {
            return $existing->load('items', 'student');
        }

        if ($items === []) {
            throw ValidationException::withMessages(['items' => 'Tick at least one admission.']);
        }

        if ($offlineNo !== null && ! preg_match(self::OFFLINE_PATTERN, $offlineNo)) {
            throw ValidationException::withMessages(['offline_receipt_no' => 'Wrong offline receipt number.']);
        }

        $admissions = Admission::query()->whereIn('id', array_column($items, 'admission_id'))->get()->keyBy('id');

        $lines = [];
        foreach ($items as $item) {
            $admission = $admissions->get((int) $item['admission_id']);
            if (! $admission) {
                throw ValidationException::withMessages(['items' => 'This admission is not in your list.']);
            }

            // The phone may have used the price it had offline
            $amount = isset($item['amount']) && $item['amount'] !== null ? (float) $item['amount'] : (float) $admission->amount;

            $lines[$admission->id] = [
                'kind' => ReceiptItem::ADMISSION,
                'admission_id' => $admission->id,
                'item_key' => $admission->itemKey(),
                'description' => $admission->name,
                'amount' => round($amount, 2),
            ];
        }

        // Admission is paid once (normal fee OR an offer). After that only a
        // card replace fee is paid. Offline the phone cannot know: it is
        // saved (the money was taken) and shown as a Duplicate to check.
        if ($offlineNo === null && $admissions->contains('type', Admission::NEW_STUDENT)
            && ($paidOn = $this->admissionReceiptNo($student))) {
            throw ValidationException::withMessages([
                'items' => $student->initial_name.' already paid the admission ('.$paidOn.'). Admission is paid only once.',
            ]);
        }

        $receipt = $this->create($student, array_values($lines), $clientUuid, $by, $offlineNo, $paidAt);
        $this->smsParent($receipt);

        return $receipt;
    }

    /**
     * Fee for a new card (card_replace admissions). The key holds the new
     * card, so charging the same new card twice shows as a duplicate.
     *
     * @param  \Illuminate\Support\Collection<int, Admission>  $admissions
     */
    public function payCardReplace(Student $student, $admissions, string $newCard, string $clientUuid, ?User $by = null): Receipt
    {
        $lines = $admissions->map(fn (Admission $a) => [
            'kind' => ReceiptItem::CARD_REPLACE,
            'admission_id' => $a->id,
            'item_key' => 'card_replace:'.$newCard,
            'description' => $a->name.' ('.$newCard.')',
            'amount' => round((float) $a->amount, 2),
        ])->values()->all();

        return $this->create($student, $lines, $clientUuid, $by, null, null);
    }

    /**
     * Class fees (lines built by ClassFeeService) with how it was paid.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function payClassFees(Student $student, array $lines, string $clientUuid, ?User $by, string $method = 'cash', ?string $reference = null, ?string $offlineNo = null, ?Carbon $paidAt = null): Receipt
    {
        $receipt = $this->create($student, $lines, $clientUuid, $by, $offlineNo, $paidAt);
        $receipt->forceFill(['payment_method' => $method, 'reference_no' => $reference])->save();
        $this->smsParent($receipt);

        return $receipt;
    }

    /**
     * Receipt SMS to the parent, only when the tutor turned it on AND has an
     * approved sender ID (never in Nexora's name). A failed SMS does not
     * stop the payment.
     */
    public function smsParent(Receipt $receipt): void
    {
        $tenant = Tenant::query()->find($receipt->tenant_id);

        // Class fee receipts follow the "Class fees" SMS switch, the rest "Receipts"
        $isClassFee = $receipt->items->contains('kind', ReceiptItem::CLASS_FEE);
        $on = $isClassFee ? $tenant?->sms_class_fee : $tenant?->sms_receipts;

        if (! $on || $tenant->sms_sender_status !== Tenant::SENDER_APPROVED || ! $tenant->sms_sender_name) {
            return;
        }

        $student = $receipt->student;
        if (! $student?->guardian_mobile) {
            return;
        }

        $items = $receipt->items->pluck('description')->implode(', ');
        $message = sprintf(
            '%s: Received Rs. %s from %s (%s). Receipt %s. Thank you.',
            $tenant->name,
            number_format((float) $receipt->total, 2),
            $student->initial_name,
            $items,
            $receipt->receipt_no,
        );

        try {
            $result = app(SmsService::class)->withSender($tenant->sms_sender_name)->send($student->guardian_mobile, $message);
            $status = $result['success'] ? 'sent' : 'failed';
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
        }

        $receipt->forceFill(['sms_status' => $status])->saveQuietly();
    }

    /** @param  array<int, array{kind: string, admission_id?: int|null, item_key: string, description: string, amount: float}>  $lines */
    protected function create(Student $student, array $lines, string $clientUuid, ?User $by, ?string $offlineNo, ?Carbon $paidAt): Receipt
    {
        return DB::transaction(function () use ($student, $lines, $clientUuid, $by, $offlineNo, $paidAt) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail(app(TenantContext::class)->id());
            $sequence = $tenant->last_receipt_number + 1;
            $tenant->forceFill(['last_receipt_number' => $sequence])->save();

            $receipt = Receipt::create([
                'student_id' => $student->id,
                'client_uuid' => $clientUuid,
                'sequence' => $sequence,
                'receipt_no' => self::number($sequence),
                'offline_receipt_no' => $offlineNo,
                'total' => array_sum(array_column($lines, 'amount')),
                // An offline payment keeps the time it was taken (not in the future)
                'paid_at' => $paidAt && $paidAt->isPast() ? $paidAt : now(),
                'received_by' => $by?->id,
            ]);

            foreach ($lines as $line) {
                $receipt->items()->create($line + ['student_id' => $student->id]);
            }

            return $receipt->load('items', 'student');
        });
    }

    public function cancel(Receipt $receipt, User $by, string $reason): void
    {
        if ($receipt->isCancelled()) {
            throw ValidationException::withMessages(['reason' => 'This receipt is already cancelled.']);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Write why it is cancelled.']);
        }

        $receipt->forceFill([
            'cancelled_at' => now(),
            'cancel_reason' => trim($reason),
            'cancelled_by' => $by->id,
        ])->save();
    }

    public static function number(int $sequence): string
    {
        return self::PREFIX.str_pad((string) $sequence, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Item ids that the same student also paid on another valid receipt.
     *
     * @param  Collection<int, Receipt>  $receipts  with items
     * @return array<int, true>  receipt_item id => true
     */
    public function duplicates(Collection $receipts): array
    {
        $items = $receipts->flatMap->items;
        if ($items->isEmpty()) {
            return [];
        }

        $paid = ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->whereNull('receipts.cancelled_at')
            ->whereIn('receipt_items.student_id', $items->pluck('student_id')->unique())
            ->whereIn('receipt_items.item_key', $items->pluck('item_key')->unique())
            ->get(['receipt_items.id', 'receipt_items.student_id', 'receipt_items.item_key', 'receipt_items.receipt_id'])
            ->groupBy(fn ($row) => $row->student_id.'|'.$row->item_key);

        $cancelled = $receipts->filter->isCancelled()->pluck('id')->all();
        $out = [];

        foreach ($items as $item) {
            if (in_array($item->receipt_id, $cancelled, true)) {
                continue;
            }

            $same = $paid->get($item->student_id.'|'.$item->item_key, collect());
            if ($same->where('receipt_id', '!=', $item->receipt_id)->isNotEmpty()) {
                $out[$item->id] = true;
            }
        }

        return $out;
    }

    /**
     * Students who have not paid ANY "new student" admission yet.
     * The tutor's admissions are choices (e.g. normal fee or an offer):
     * paying one of them (even a Rs. 0 offer) is enough.
     *
     * @return array<int, array{student: Student, admissions: \Illuminate\Support\Collection<int, Admission>, total: float}>
     */
    public function unpaidAdmissions(?string $search = null, int $limit = 200): array
    {
        $admissions = Admission::query()
            ->where('type', Admission::NEW_STUDENT)
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        if ($admissions->isEmpty()) {
            return [];
        }

        // student_id => [admission_id => true] (paid on a valid receipt)
        $paid = [];
        ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->whereNull('receipts.cancelled_at')
            ->where('receipt_items.kind', ReceiptItem::ADMISSION)
            ->get(['receipt_items.student_id', 'receipt_items.admission_id'])
            ->each(function ($row) use (&$paid) {
                $paid[$row->student_id][$row->admission_id] = true;
            });

        $search = trim((string) $search);
        $students = Student::query()
            ->with('grade')
            ->where('is_active', true)
            ->when($search !== '', function ($q) use ($search) {
                $card = \App\Support\CardNumber::normalize($search);
                $q->where(fn ($w) => $w
                    ->where('initial_name', 'like', '%'.$search.'%')
                    ->orWhere('full_name', 'like', '%'.$search.'%')
                    ->orWhere('card_number', $card ?? $search));
            })
            ->orderBy('initial_name')
            ->get();

        $out = [];
        foreach ($students as $student) {
            if (! empty($paid[$student->id])) {
                continue;
            }
            $out[] = ['student' => $student, 'admissions' => $admissions, 'total' => (float) $admissions->min('amount')];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /** Active admissions for a student, with what is already paid */
    public function admissionsFor(Student $student): array
    {
        $paid = ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->whereNull('receipts.cancelled_at')
            ->where('receipt_items.student_id', $student->id)
            ->where('receipt_items.kind', ReceiptItem::ADMISSION)
            ->get(['receipt_items.admission_id', 'receipts.receipt_no'])
            ->keyBy('admission_id');

        return Admission::query()
            ->where('type', Admission::NEW_STUDENT)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $paid->keys()))
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->map(fn (Admission $a) => $a->toApi() + [
                'paid' => $paid->has($a->id),
                'receipt_no' => $paid->get($a->id)?->receipt_no,
            ])
            ->values()
            ->all();
    }

    /** The receipt number of the student's admission (any new student admission), or null */
    public function admissionReceiptNo(Student $student): ?string
    {
        return ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->join('admissions', 'admissions.id', '=', 'receipt_items.admission_id')
            ->whereNull('receipts.cancelled_at')
            ->where('receipt_items.student_id', $student->id)
            ->where('receipt_items.kind', ReceiptItem::ADMISSION)
            ->where('admissions.type', Admission::NEW_STUDENT)
            ->orderBy('receipts.id')
            ->value('receipts.receipt_no');
    }

    /** What the app / web shows and prints */
    public function toApi(Receipt $receipt, array $duplicates = []): array
    {
        $receipt->loadMissing('items', 'student');
        $tenant = Tenant::query()->find($receipt->tenant_id);

        return [
            'id' => $receipt->id,
            'client_uuid' => $receipt->client_uuid,
            'receipt_no' => $receipt->receipt_no,
            'offline_receipt_no' => $receipt->offline_receipt_no,
            'total' => (float) $receipt->total,
            'payment_method' => $receipt->payment_method ?? 'cash',
            'reference_no' => $receipt->reference_no,
            'paid_at' => $receipt->paid_at?->toIso8601String(),
            'cancelled' => $receipt->isCancelled(),
            'cancel_reason' => $receipt->cancel_reason,
            'sms_status' => $receipt->sms_status,
            'student' => [
                'id' => $receipt->student?->id,
                'name' => $receipt->student?->initial_name,
                'card_number' => $receipt->student?->card_number,
            ],
            'tutor' => ['name' => $tenant?->name],
            'items' => $receipt->items->map(fn (ReceiptItem $i) => [
                'id' => $i->id,
                'kind' => $i->kind,
                'admission_id' => $i->admission_id,
                'class_category_id' => $i->class_category_id,
                'fee_month' => $i->fee_month?->format('Y-m'),
                'class_session_id' => $i->class_session_id,
                'description' => $i->description,
                'amount' => (float) $i->amount,
                'duplicate' => isset($duplicates[$i->id]),
            ])->values()->all(),
        ];
    }
}
