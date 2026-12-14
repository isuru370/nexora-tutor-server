<?php

namespace App\Services\Auth;

use App\Mail\EmailCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Checks the tutor's email with a 6-digit code (app and web).
 * Same rules as the SMS login code: hashed, 10 minutes, 5 tries,
 * 3 codes per 10 minutes.
 */
class EmailVerificationService
{
    public const EXPIRES_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;
    public const MAX_REQUESTS = 3;

    /** @throws OtpException */
    public function send(User $user): void
    {
        if (! filled($user->email)) {
            throw new OtpException('Add your email to your profile first.', 422);
        }

        if ($user->email_verified_at) {
            throw new OtpException('Your email is already verified.', 422);
        }

        $recent = DB::table('email_verifications')
            ->where('user_id', $user->id)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->count();

        if ($recent >= self::MAX_REQUESTS) {
            throw new OtpException('Too many codes asked. Please try again in 10 minutes.', 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('email_verifications')
            ->where('user_id', $user->id)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $id = DB::table('email_verifications')->insertGetId([
            'user_id' => $user->id,
            'email' => $user->email,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::EXPIRES_MINUTES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            Mail::to($user->email)->send(new EmailCodeMail($code, (string) $user->name));
        } catch (Throwable $e) {
            DB::table('email_verifications')->where('id', $id)->delete();
            report($e);

            throw new OtpException('Could not send the email. Please check the address and try again.', 503);
        }
    }

    /** @throws OtpException */
    public function verify(User $user, string $code): void
    {
        $error = DB::transaction(function () use ($user, $code) {
            $row = DB::table('email_verifications')
                ->where('user_id', $user->id)
                ->where('email', $user->email)
                ->whereNull('used_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (! $row || now()->greaterThan($row->expires_at)) {
                return new OtpException('This code has expired. Please ask for a new code.', 422);
            }

            if ($row->attempts >= self::MAX_ATTEMPTS) {
                return new OtpException('Too many wrong tries. Please ask for a new code.', 429);
            }

            DB::table('email_verifications')->where('id', $row->id)->increment('attempts');

            if (! Hash::check($code, $row->code_hash)) {
                $left = self::MAX_ATTEMPTS - $row->attempts - 1;

                return new OtpException($left > 0 ? "Wrong code. {$left} tries left." : 'Too many wrong tries. Please ask for a new code.', 422);
            }

            DB::table('email_verifications')->where('id', $row->id)->update(['used_at' => now()]);
            $user->forceFill(['email_verified_at' => now()])->save();

            return null;
        });

        if ($error) {
            throw $error;
        }
    }
}
