<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Makes an uploaded image small before it goes into MySQL.
 *
 *   photo: JPEG (quality 75), white behind transparent parts
 *   logo:  PNG, transparency kept
 */
class ImageResizer
{
    public const MAX_INPUT_BYTES = 5 * 1024 * 1024;

    public const MAX_STORED_BYTES = 400 * 1024;   // only when GD is missing

    /**
     * @return array{0: string, 1: string} [bytes, mime]
     *
     * @throws ValidationException (field "photo" / given field)
     */
    public static function shrink(string $bytes, int $maxSide, bool $keepPng = false, string $field = 'photo', int $quality = 75, int $minSide = 0): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_INPUT_BYTES) {
            throw ValidationException::withMessages([$field => 'The image must be smaller than 5 MB.']);
        }

        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages([$field => 'The image must be a JPEG, PNG or WebP.']);
        }

        if (! function_exists('imagecreatefromstring')) {
            if (strlen($bytes) > self::MAX_STORED_BYTES) {
                throw ValidationException::withMessages([$field => 'The image is too large (max 400 KB).']);
            }

            return [$bytes, $info['mime']];
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages([$field => 'The image could not be read.']);
        }

        [$width, $height] = [imagesx($image), imagesy($image)];

        // Receipts: a tiny picture cannot be read
        if ($minSide > 0 && min($width, $height) < $minSide) {
            imagedestroy($image);
            throw ValidationException::withMessages([$field => "The picture is too small to read. Take a clear photo (at least {$minSide} pixels)."]);
        }
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $small = imagecreatetruecolor($newWidth, $newHeight);

        if ($keepPng) {
            imagealphablending($small, false);
            imagesavealpha($small, true);
            imagefill($small, 0, 0, imagecolorallocatealpha($small, 0, 0, 0, 127));
        } else {
            imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        }

        imagecopyresampled($small, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $keepPng ? imagepng($small, null, 8) : imagejpeg($small, null, $quality);
        $out = (string) ob_get_clean();

        imagedestroy($image);
        imagedestroy($small);

        return [$out, $keepPng ? 'image/png' : 'image/jpeg'];
    }

    /** base64 from the app ("data:image/...;base64," allowed) -> bytes */
    public static function fromBase64(string $base64, string $field = 'photo'): string
    {
        $bytes = base64_decode(preg_replace('/^data:image\/\w+;base64,/', '', trim($base64)), true);

        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages([$field => 'The image could not be read.']);
        }

        return $bytes;
    }
}
