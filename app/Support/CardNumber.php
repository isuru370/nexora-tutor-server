<?php

namespace App\Support;

/**
 * The number on a printed student QR card.
 *
 *   " sa-11045 "            -> SA-11045
 *   {"std_ID":"SA11045"}    -> SA11045   (old Nexora cards)
 */
class CardNumber
{
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        // Old cards hold JSON
        if (str_starts_with($value, '{')) {
            $json = json_decode($value, true);
            if (is_array($json)) {
                $value = (string) ($json['std_ID'] ?? $json['card'] ?? $json['id'] ?? reset($json) ?: '');
            }
        }

        $value = strtoupper(preg_replace('/\s+/', '', $value));

        return $value === '' ? null : $value;
    }
}
