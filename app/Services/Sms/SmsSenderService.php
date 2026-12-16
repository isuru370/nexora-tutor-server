<?php

namespace App\Services\Sms;

use App\Models\SmsSenderPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ImageResizer;
use App\Support\PlatformSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SMS sender ID for a tutor:
 *
 *   1. tutor reads the prices, types a name and accepts   -> status "payment"
 *   2. tutor pays to the Nexora bank account and uploads
 *      a clear receipt (photo or PDF, kept in the DB)      -> status "requested"
 *   3. Nexora admin checks the receipt:
 *        OK          -> status "approved"
 *        not clear   -> status "payment" again, with a note
 */
class SmsSenderService
{
    public const MAX_PDF_BYTES = 5 * 1024 * 1024;

    /** Receipt photos: big enough to read, kept up to 2000 px */
    public const RECEIPT_MIN_SIDE = 500;

    public const RECEIPT_MAX_SIDE = 2000;

    /** Sri Lankan SMS networks allow at most 11 letters */
    public const MAX_LENGTH = 11;

    public const MIN_LENGTH = 2;

    /** Step 1 */
    public function start(Tenant $tenant, string $name, bool $accepted): void
    {
        $name = trim($name);

        if ($error = self::nameError($name)) {
            throw ValidationException::withMessages(['sender_name' => $error]);
        }

        if (! $accepted) {
            throw ValidationException::withMessages(['accept' => 'Please read the prices and tick to accept.']);
        }

        if ($tenant->sms_sender_status === Tenant::SENDER_REQUESTED) {
            throw ValidationException::withMessages(['sender_name' => 'Nexora is checking your receipt. Please wait.']);
        }

        if ($tenant->sms_sender_status === Tenant::SENDER_APPROVED) {
            throw ValidationException::withMessages(['sender_name' => 'Your sender ID is already approved. Contact Nexora to change it.']);
        }

        $tenant->forceFill([
            'sms_sender_name' => $name,
            'sms_sender_status' => Tenant::SENDER_PAYMENT,
            'sms_sender_requested_at' => now(),
            'sms_sender_note' => null,
        ])->save();
    }

    /**
     * Step 2. $file: web upload; $base64: from the app (photo or PDF).
     */
    public function uploadReceipt(Tenant $tenant, User $user, UploadedFile|string $file): SmsSenderPayment
    {
        if ($tenant->sms_sender_status !== Tenant::SENDER_PAYMENT) {
            throw ValidationException::withMessages(['receipt' => match ($tenant->sms_sender_status) {
                Tenant::SENDER_REQUESTED => 'Your receipt is already with Nexora. Please wait.',
                Tenant::SENDER_APPROVED => 'Your sender ID is already approved.',
                default => 'First choose a sender ID name and accept the prices.',
            }]);
        }

        [$bytes, $mime] = self::readReceipt($file);

        return DB::transaction(function () use ($tenant, $user, $bytes, $mime) {
            $payment = SmsSenderPayment::create([
                'tenant_id' => $tenant->id,
                'sender_name' => $tenant->sms_sender_name,
                'amount' => (float) (PlatformSettings::get('sender_id_fee') ?? 0),
                'receipt_mime' => $mime,
                'receipt' => base64_encode($bytes),
                'receipt_bytes' => strlen($bytes),
                'status' => SmsSenderPayment::PENDING,
                'uploaded_by' => $user->id,
            ]);

            $tenant->forceFill([
                'sms_sender_status' => Tenant::SENDER_REQUESTED,
                'sms_sender_note' => null,
            ])->save();

            return $payment;
        });
    }

    /** Step 3 (Nexora admin) */
    public function review(SmsSenderPayment $payment, User $admin, bool $ok, ?string $note): void
    {
        if ($payment->status !== SmsSenderPayment::PENDING) {
            throw ValidationException::withMessages(['note' => 'This receipt was already checked.']);
        }

        if (! $ok && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Tell the tutor what is wrong with the receipt.']);
        }

        DB::transaction(function () use ($payment, $admin, $ok, $note) {
            $payment->forceFill([
                'status' => $ok ? SmsSenderPayment::APPROVED : SmsSenderPayment::REJECTED,
                'note' => $note,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            $payment->tenant->forceFill([
                'sms_sender_status' => $ok ? Tenant::SENDER_APPROVED : Tenant::SENDER_PAYMENT,
                'sms_sender_note' => $ok ? null : $note,
            ])->save();
        });
    }

    /** Clear message for a bad sender ID name, or null when it is OK */
    public static function nameError(string $name): ?string
    {
        $length = mb_strlen($name);

        if ($length > self::MAX_LENGTH) {
            return 'Sender ID එකට අකුරු '.self::MAX_LENGTH.' කට වඩා බැහැ. ඔබ අකුරු '.$length.' ක් ගහලා තියෙනවා. '
                .'(Max '.self::MAX_LENGTH.' letters, you typed '.$length.'.)';
        }

        if ($length < self::MIN_LENGTH) {
            return 'Sender ID එකට අවම වශයෙන් අකුරු '.self::MIN_LENGTH.' ක් ඕනේ. (At least '.self::MIN_LENGTH.' letters.)';
        }

        if (! preg_match('/^[A-Za-z0-9 ]+$/', $name) || ! preg_match('/[A-Za-z]/', $name)) {
            return 'ඉංග්‍රීසි අකුරු සහ ඉලක්කම් පමණයි, අඩුම තරමින් එක අකුරක් ඕනේ (උදා: SamanMaths). '
                .'(English letters and numbers only.)';
        }

        return null;
    }

    /** @return array{0: string, 1: string} [bytes, mime] */
    public static function readReceipt(UploadedFile|string $file): array
    {
        if ($file instanceof UploadedFile) {
            if (! $file->isValid()) {
                throw ValidationException::withMessages(['receipt' => 'The file could not be uploaded. Please try again.']);
            }
            $bytes = (string) file_get_contents($file->getRealPath());
        } else {
            $clean = preg_replace('/^data:[\w\/.+-]+;base64,/', '', trim($file));
            $bytes = base64_decode((string) $clean, true);
            if ($bytes === false || $bytes === '') {
                throw ValidationException::withMessages(['receipt' => 'The file could not be read.']);
            }
        }

        // PDF from the bank app / internet banking
        if (str_starts_with($bytes, '%PDF')) {
            if (strlen($bytes) > self::MAX_PDF_BYTES) {
                throw ValidationException::withMessages(['receipt' => 'The PDF must be smaller than 5 MB.']);
            }

            return [$bytes, 'application/pdf'];
        }

        // Photo / screenshot: must be big enough to read
        return ImageResizer::shrink($bytes, self::RECEIPT_MAX_SIDE, false, 'receipt', 85, self::RECEIPT_MIN_SIDE);
    }

    /** What the tutor sees (app + web) */
    public static function info(Tenant $tenant): array
    {
        $last = SmsSenderPayment::query()->withoutReceipt()
            ->where('tenant_id', $tenant->id)
            ->latest('id')
            ->first();

        return [
            'name' => $tenant->sms_sender_name,
            'status' => $tenant->sms_sender_status,
            'note' => $tenant->sms_sender_note,
            'requested_at' => $tenant->sms_sender_requested_at?->toIso8601String(),
            'receipt' => $last ? [
                'status' => $last->status,
                'amount' => (float) $last->amount,
                'uploaded_at' => $last->created_at?->toIso8601String(),
                'note' => $last->note,
            ] : null,
        ];
    }
}
