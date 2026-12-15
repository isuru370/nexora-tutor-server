<?php

namespace App\Services\Auth;

use App\Models\OtpCode;
use App\Services\Sms\SmsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Login codes sent by SMS.
 *
 *  - The code is stored hashed, never in plain text.
 *  - One number may ask for `max_requests` codes per `request_window_minutes`.
 *  - A code expires after `expires_minutes` and allows `max_attempts` tries.
 *  - Asking for a new code makes the old ones unusable.
 */
class OtpService
{
    public const PURPOSE_LOGIN = 'login';

    public function __construct(protected SmsService $sms)
    {
    }

    /**
     * @return array{expires_in: int}
     *
     * @throws OtpException
     */
    public function send(string $mobile, ?string $ip = null, string $purpose = self::PURPOSE_LOGIN): array
    {
        $config = config('services.otp');
        $window = now()->subMinutes($config['request_window_minutes']);

        $recent = OtpCode::query()
            ->where('mobile', $mobile)
            ->where('purpose', $purpose)
            ->where('created_at', '>=', $window)
            ->orderBy('created_at')
            ->get(['created_at']);

        if ($recent->count() >= $config['max_requests']) {
            $retryAfter = max(1, (int) now()->diffInSeconds(
                $recent->first()->created_at->copy()->addMinutes($config['request_window_minutes'])
            ));

            throw new OtpException(
                'Too many codes requested. Please try again in '.ceil($retryAfter / 60).' minutes.',
                429,
                ['retry_after' => $retryAfter],
            );
        }

        $isTestNumber = $this->isTestNumber($mobile);
        $code = $isTestNumber ? (string) $config['test_code'] : $this->generate($config['length']);

        // Old codes for this number can no longer be used
        OtpCode::query()
            ->where('mobile', $mobile)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $otp = OtpCode::create([
            'mobile' => $mobile,
            'code_hash' => Hash::make($code),
            'purpose' => $purpose,
            'expires_at' => now()->addMinutes($config['expires_minutes']),
            'ip_address' => $ip,
        ]);

        if (! $isTestNumber) {
            $result = $this->sms->send(
                $mobile,
                "Your Nexora Tutor code is {$code}. It expires in {$config['expires_minutes']} minutes. Do not share it with anyone."
            );

            if (! $result['success']) {
                $otp->delete();

                throw new OtpException('Could not send the SMS. Please try again.', 503);
            }
        }

        return ['expires_in' => $config['expires_minutes'] * 60];
    }

    /**
     * Checks the code and uses it up.
     *
     * @throws OtpException
     */
    public function verify(string $mobile, string $code, string $purpose = self::PURPOSE_LOGIN): void
    {
        $maxAttempts = (int) config('services.otp.max_attempts');

        // The attempt count must be saved even when the code is wrong, so
        // the exception is thrown after the transaction commits.
        $error = DB::transaction(function () use ($mobile, $code, $purpose, $maxAttempts) {
            $otp = OtpCode::query()
                ->where('mobile', $mobile)
                ->where('purpose', $purpose)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $otp || $otp->isExpired()) {
                return new OtpException('This code has expired. Please request a new code.', 422);
            }

            if ($otp->attempts >= $maxAttempts) {
                return new OtpException('Too many wrong tries. Please request a new code.', 429);
            }

            $otp->increment('attempts');

            if (! Hash::check($code, $otp->code_hash)) {
                $left = $maxAttempts - $otp->attempts;

                return new OtpException(
                    $left > 0 ? "Wrong code. {$left} tries left." : 'Too many wrong tries. Please request a new code.',
                    422,
                    ['attempts_left' => max(0, $left)],
                );
            }

            $otp->forceFill(['used_at' => now()])->save();

            return null;
        });

        if ($error) {
            throw $error;
        }
    }

    protected function generate(int $length): string
    {
        return str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
    }

    protected function isTestNumber(string $mobile): bool
    {
        $config = config('services.otp');

        // .env may say 0700000001 or 94700000001
        $numbers = array_map(fn ($n) => \App\Support\Phone::normalize(trim((string) $n)), (array) $config['test_numbers']);

        return filled($config['test_code']) && in_array($mobile, $numbers, true);
    }
}
