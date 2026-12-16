<?php

namespace App\Services\Sms;

use App\Models\Tenant;
use App\Support\SmsText;
use Throwable;

/**
 * SMS from a tutor to parents, in the tutor's own sender ID, paid from the
 * tutor's SMS balance. With no balance nothing is sent.
 *
 * Returns 'sent', 'failed', 'no_balance' or 'off' (no approved sender ID).
 */
class TutorSms
{
    public const SENT = 'sent';
    public const FAILED = 'failed';
    public const NO_BALANCE = 'no_balance';
    public const OFF = 'off';

    public function __construct(protected SmsService $sms, protected SmsCredits $credits)
    {
    }

    /** SMS one message to these numbers takes from the balance */
    public static function cost(array $numbers, string $message): int
    {
        return count(array_filter($numbers)) * SmsText::parts(SmsText::english($message));
    }

    /** @param  string|array<int, string>  $numbers */
    public function send(Tenant $tenant, string|array $numbers, string $message, string $what, ?string $reference = null): string
    {
        if (! $tenant->canSendSms()) {
            return self::OFF;
        }

        $numbers = array_values(array_unique(array_filter((array) $numbers)));
        $sms = self::cost($numbers, $message);
        if ($sms === 0) {
            return self::FAILED;
        }

        if (! $this->credits->take($tenant, $sms, $what, $reference)) {
            return self::NO_BALANCE;
        }

        try {
            $ok = (bool) ($this->sms->withSender($tenant->sms_sender_name)->sendTo($numbers, $message)['success'] ?? false);
        } catch (Throwable $e) {
            report($e);
            $ok = false;
        }

        if (! $ok) {
            $this->credits->giveBack($tenant, $sms, $what, $reference);
        }

        return $ok ? self::SENT : self::FAILED;
    }
}
