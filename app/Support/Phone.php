<?php

namespace App\Support;

/**
 * Sri Lankan mobile numbers, always stored as 94XXXXXXXXX.
 *
 *   0771234567 / 771234567 / +94 77 123 4567 / 94771234567  ->  94771234567
 */
class Phone
{
    public static function normalize(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '94'.substr($digits, 1);
        } elseif (strlen($digits) === 9 && str_starts_with($digits, '7')) {
            $digits = '94'.$digits;
        }

        return self::isValid($digits) ? $digits : null;
    }

    /** 94 + 7X + 7 digits */
    public static function isValid(string $digits): bool
    {
        return (bool) preg_match('/^947\d{8}$/', $digits);
    }

    /** 94771234567 -> 077 123 4567 (for display) */
    public static function display(string $normalized): string
    {
        $local = '0'.substr($normalized, 2);

        return substr($local, 0, 3).' '.substr($local, 3, 3).' '.substr($local, 6);
    }
}
