<?php

namespace App\Services\Sms;

use App\Models\SmsLedger;
use App\Models\SmsTopup;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SMS top-up:
 *   1. the tutor pays Rs. X to the Nexora bank account and uploads the receipt
 *      -> SMS = floor(X / rate) is shown and kept (the rate of that day)
 *   2. Nexora checks the receipt: OK -> the SMS are added; not clear -> a note
 */
class SmsTopupService
{
    public function __construct(protected SmsCredits $credits)
    {
    }

    public function upload(Tenant $tenant, User $user, float $amount, UploadedFile|string $file): SmsTopup
    {
        if (! $tenant->canSendSms()) {
            throw ValidationException::withMessages(['amount' => 'First get your SMS sender ID approved.']);
        }

        $min = (float) (PlatformSettings::get('sms_topup_min') ?: 0);
        if ($amount < $min || $amount > 1_000_000) {
            throw ValidationException::withMessages(['amount' => 'The smallest top-up is Rs. '.number_format($min, 2).'.']);
        }

        if (SmsTopup::query()->where('tenant_id', $tenant->id)->where('status', SmsTopup::PENDING)->exists()) {
            throw ValidationException::withMessages(['amount' => 'Your last receipt is still with Nexora. Please wait until it is checked.']);
        }

        [$bytes, $mime] = SmsSenderService::readReceipt($file);
        $rate = SmsCredits::rate();

        return SmsTopup::create([
            'tenant_id' => $tenant->id,
            'amount' => round($amount, 2),
            'rate' => $rate,
            'sms' => SmsCredits::smsFor($amount, $rate),
            'receipt_mime' => $mime,
            'receipt' => base64_encode($bytes),
            'receipt_bytes' => strlen($bytes),
            'status' => SmsTopup::PENDING,
            'uploaded_by' => $user->id,
        ]);
    }

    public function review(SmsTopup $topup, User $admin, bool $ok, ?string $note): void
    {
        if ($topup->status !== SmsTopup::PENDING) {
            throw ValidationException::withMessages(['note' => 'This receipt was already checked.']);
        }

        if (! $ok && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Tell the tutor what is wrong with the receipt.']);
        }

        DB::transaction(function () use ($topup, $admin, $ok, $note) {
            $topup->forceFill([
                'status' => $ok ? SmsTopup::APPROVED : SmsTopup::REJECTED,
                'note' => $note,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            if ($ok) {
                $this->credits->add($topup->tenant, $topup->sms, SmsLedger::TOPUP, 'topup-'.$topup->id, $admin->id, (float) $topup->rate);
            }
        });
    }

    /** What the tutor sees (app + web) */
    public static function info(Tenant $tenant, int $history = 30): array
    {
        $topups = SmsTopup::query()->withoutReceipt()->where('tenant_id', $tenant->id)->latest('id')->limit(10)->get();
        $ledger = SmsLedger::query()->where('tenant_id', $tenant->id)->latest('id')->limit($history)->get();

        return [
            'balance' => (int) $tenant->sms_balance,
            'rate' => SmsCredits::rate(),
            'min' => (float) (PlatformSettings::get('sms_topup_min') ?: 0),
            'low' => (int) $tenant->sms_balance < 50,
            'can_top_up' => $tenant->canSendSms(),
            'pending' => $topups->firstWhere('status', SmsTopup::PENDING) !== null,
            'bank' => PlatformSettings::bank(),
            'topups' => $topups->map(fn (SmsTopup $t) => [
                'id' => $t->id,
                'amount' => (float) $t->amount,
                'sms' => $t->sms,
                'status' => $t->status,
                'note' => $t->note,
                'uploaded_at' => $t->created_at?->toIso8601String(),
            ])->values(),
            'history' => $ledger->map(fn (SmsLedger $l) => [
                'type' => $l->type,
                'sms' => $l->sms,
                'balance' => $l->balance,
                'what' => $l->what,
                'reference' => $l->reference,
                'at' => $l->created_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
