<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Prices and settings Nexora (super admin) sets on the web: /admin/settings.
 * Kept in the platform_settings table.
 */
class PlatformSettings
{
    /** key => [label, default, money|text] */
    public const FIELDS = [
        'sender_id_fee' => ['SMS sender ID (one time), Rs.', '4800', 'money'],
        'sms_rate_english' => ['One English SMS (160 letters), Rs.', '0.70', 'money'],
        'sms_rate_sinhala' => ['One Sinhala / Tamil SMS (70 letters), Rs.', '0.70', 'money'],
        'sms_topup_min' => ['Smallest SMS top-up, Rs.', '500', 'money'],

        // Only Nexora sees this (profit on the SMS page)
        'sms_cost' => ['What one SMS costs Nexora (tutors do not see this), Rs.', '0.57', 'money'],

        // Where tutors pay the sender ID fee
        'bank_name' => ['Bank', null, 'text'],
        'bank_branch' => ['Branch', null, 'text'],
        'bank_account_name' => ['Account name', null, 'text'],
        'bank_account_number' => ['Account number', null, 'text'],
    ];

    private const CACHE_KEY = 'platform_settings';

    /** @return array<string, string|null> */
    public static function all(): array
    {
        $saved = Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('platform_settings')->pluck('value', 'key')->all());

        $values = [];
        foreach (self::FIELDS as $key => [, $default]) {
            $values[$key] = array_key_exists($key, $saved) ? $saved[$key] : $default;
        }

        return $values;
    }

    public static function get(string $key): ?string
    {
        return self::all()[$key] ?? null;
    }

    /** @param  array<string, string|null>  $values */
    public static function save(array $values): void
    {
        $now = now();

        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::FIELDS)) {
                continue;
            }

            DB::table('platform_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value === '' ? null : $value, 'updated_at' => $now, 'created_at' => $now],
            );
        }

        Cache::forget(self::CACHE_KEY);
    }

    /** What the tutor sees before asking for a sender name */
    public static function smsPricing(): array
    {
        $all = self::all();
        $money = fn ($v) => $v === null ? null : (float) $v;

        return [
            'sender_id_fee' => $money($all['sender_id_fee']),
            'sms_rate_english' => $money($all['sms_rate_english']),
            'sms_rate_sinhala' => $money($all['sms_rate_sinhala']),
            'sms_topup_min' => $money($all['sms_topup_min']),
            'english_chars_per_sms' => 160,
            'sinhala_chars_per_sms' => 70,
        ];
    }

    /** Bank account the tutor pays into */
    public static function bank(): array
    {
        $all = self::all();

        return [
            'bank_name' => $all['bank_name'],
            'branch' => $all['bank_branch'],
            'account_name' => $all['bank_account_name'],
            'account_number' => $all['bank_account_number'],
        ];
    }
}
