<?php

namespace App\Services\Auth;

use App\Mail\EmailCodeMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * 6-digit codes by email (hashed, 10 minutes, 5 tries, 3 codes per 10 minutes).
 *
 *   verify        the tutor checks their email address (app and web)
 *   admin_login   2nd step every time a super admin opens the admin panel
 */
class EmailVerificationService
{
    public const EXPIRES_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;
    public const MAX_REQUESTS = 3;

    public const VERIFY = 'verify';
    public const ADMIN_LOGIN = 'admin_login';

    /* ---------------- Tutor: check the email address ---------------- */

    /** @throws OtpException */
    public function send(User $user): void
    {
        if (! filled($user->email)) {
            throw new OtpException('Add your email to your profile first.', 422);
        }

        if ($user->email_verified_at) {
            throw new OtpException('Your email is already verified.', 422);
        }

        $this->issue($user, $user->email, self::VERIFY, 'Enter this code in Nexora Tutor to verify your email:');
    }

    /** @throws OtpException */
    public function verify(User $user, string $code): void
    {
        $this->check($user, $user->email, self::VERIFY, $code);
        $user->forceFill(['email_verified_at' => now()])->save();
    }

    /* ---------------- Super admin: 2nd login step ---------------- */

    /** Where the admin code goes: the admin's email, else NEXORA_ADMIN_EMAIL */
    public static function adminEmail(User $user): ?string
    {
        return filled($user->email) ? $user->email : config('services.nexora.admin_email');
    }

    /** @throws OtpException */
    public function sendAdminCode(User $user): string
    {
        $email = self::adminEmail($user);

        if (! filled($email)) {
            throw new OtpException('No email for this admin. Set NEXORA_ADMIN_EMAIL in .env.', 422);
        }

        $this->issue($user, $email, self::ADMIN_LOGIN, 'Someone is opening the Nexora admin panel with your number. If it is you, enter this code:');

        return $email;
    }

    /** @throws OtpException */
    public function verifyAdminCode(User $user, string $code): void
    {
        $this->check($user, (string) self::adminEmail($user), self::ADMIN_LOGIN, $code);
    }

    /* ------------------------------------------------------------------ */

    /** @throws OtpException */
    private function issue(User $user, string $email, string $purpose, string $intro): void
    {
        $recent = DB::table('email_verifications')
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->where('created_at', '>=', now()->subMinutes(10))
            ->count();

        if ($recent >= self::MAX_REQUESTS) {
            throw new OtpException('Too many codes asked. Please try again in 10 minutes.', 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('email_verifications')
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $id = DB::table('email_verifications')->insertGetId([
            'user_id' => $user->id,
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::EXPIRES_MINUTES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            Mail::to($email)->send(new EmailCodeMail($code, (string) $user->name, $intro));
        } catch (Throwable $e) {
            DB::table('email_verifications')->where('id', $id)->delete();
            report($e);

            throw new OtpException('Could not send the email. Please check the address and try again.', 503);
        }
    }

    /** @throws OtpException */
    private function check(User $user, string $email, string $purpose, string $code): void
    {
        $error = DB::transaction(function () use ($user, $email, $purpose, $code) {
            $row = DB::table('email_verifications')
                ->where('user_id', $user->id)
                ->where('email', $email)
                ->where('purpose', $purpose)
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

            return null;
        });

        if ($error) {
            throw $error;
        }
    }
}
