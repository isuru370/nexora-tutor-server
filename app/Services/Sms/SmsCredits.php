<?php

namespace App\Services\Sms;

use App\Models\SmsLedger;
use App\Models\Tenant;
use App\Support\PlatformSettings;
use Illuminate\Support\Facades\DB;

/**
 * A tutor's SMS balance (tenants.sms_balance, in SMS). Every change is a
 * sms_ledger row with the balance after it.
 *
 *   take()   before sending: false when there are not enough SMS
 *   giveBack()  the provider did not send it
 *   add()    an approved top-up (or Nexora adds by hand)
 */
class SmsCredits
{
    /** Rs. the tutor pays for one SMS (English and Sinhala are the same price) */
    public static function rate(): float
    {
        return (float) (PlatformSettings::get('sms_rate_english') ?: 0.70);
    }

    /** Rs. one SMS costs Nexora */
    public static function cost(): float
    {
        return (float) (PlatformSettings::get('sms_cost') ?: 0);
    }

    /** SMS a payment buys: Rs. 1000 at Rs. 0.70 -> 1428 */
    public static function smsFor(float $amount, ?float $rate = null): int
    {
        $rate ??= self::rate();

        return $rate > 0 ? (int) floor(round($amount / $rate, 6)) : 0;
    }

    /** Takes $sms from the balance; false (nothing changes) when there are not enough */
    public function take(Tenant $tenant, int $sms, string $what, ?string $reference = null): bool
    {
        if ($sms <= 0) {
            return true;
        }

        return DB::transaction(function () use ($tenant, $sms, $what, $reference) {
            // One statement: two SMS at the same moment never go below zero
            $done = DB::table('tenants')->where('id', $tenant->id)->where('sms_balance', '>=', $sms)->decrement('sms_balance', $sms);
            if ($done === 0) {
                return false;
            }

            $this->log($tenant, SmsLedger::SEND, -$sms, $what, $reference);

            return true;
        });
    }

    public function giveBack(Tenant $tenant, int $sms, string $what, ?string $reference = null): void
    {
        if ($sms <= 0) {
            return;
        }

        DB::transaction(function () use ($tenant, $sms, $what, $reference) {
            DB::table('tenants')->where('id', $tenant->id)->increment('sms_balance', $sms);
            $this->log($tenant, SmsLedger::REFUND, $sms, $what, $reference);
        });
    }

    public function add(Tenant $tenant, int $sms, string $type, ?string $reference = null, ?int $userId = null, ?float $rate = null): void
    {
        DB::transaction(function () use ($tenant, $sms, $type, $reference, $userId, $rate) {
            if ($sms >= 0) {
                DB::table('tenants')->where('id', $tenant->id)->increment('sms_balance', $sms);
            } else {
                // Taking SMS off by hand: never below zero
                DB::table('tenants')->where('id', $tenant->id)->update([
                    'sms_balance' => DB::raw('CASE WHEN sms_balance >= '.(-$sms).' THEN sms_balance - '.(-$sms).' ELSE 0 END'),
                ]);
            }
            $this->log($tenant, $type, $sms, null, $reference, $userId, $rate);
        });
    }

    private function log(Tenant $tenant, string $type, int $sms, ?string $what, ?string $reference, ?int $userId = null, ?float $rate = null): void
    {
        $balance = (int) DB::table('tenants')->where('id', $tenant->id)->value('sms_balance');
        $tenant->setAttribute('sms_balance', $balance);
        $tenant->syncOriginalAttribute('sms_balance');

        SmsLedger::create([
            'tenant_id' => $tenant->id,
            'type' => $type,
            'sms' => $sms,
            'balance' => $balance,
            'what' => $what,
            'reference' => $reference,
            'rate' => $rate ?? self::rate(),
            'cost' => $type === SmsLedger::SEND || $type === SmsLedger::REFUND ? self::cost() : null,
            'user_id' => $userId,
        ]);
    }
}
