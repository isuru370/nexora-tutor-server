<?php

namespace App\Support;

/**
 * The number on a student ID card.
 *
 * The QR code on every Nexora Tutor card holds:
 *   {"name":"nexora_tutor","qr_code":"ST001"}
 *
 *   " st001 "                                   -> ST001   (typed)
 *   {"name":"nexora_tutor","qr_code":"ST001"}   -> ST001   (scanned)
 *   any other JSON                              -> null    (not our card)
 */
class CardNumber
{
    public const QR_NAME = 'nexora_tutor';

    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '{')) {
            $json = json_decode($value, true);

            if (! is_array($json) || ($json['name'] ?? null) !== self::QR_NAME || ! is_scalar($json['qr_code'] ?? null)) {
                return null;
            }

            $value = (string) $json['qr_code'];
        }

        $value = strtoupper(preg_replace('/\s+/', '', $value));

        return $value === '' ? null : $value;
    }

    /** What goes inside the QR code of card $number */
    public static function qrText(string $number): string
    {
        return json_encode(['name' => self::QR_NAME, 'qr_code' => $number], JSON_UNESCAPED_SLASHES);
    }
}
