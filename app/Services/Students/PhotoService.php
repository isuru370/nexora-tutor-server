<?php

namespace App\Services\Students;

use App\Models\Student;
use App\Models\StudentPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Student photos live in the database (student_photos), never in server files.
 * Photos are made small first: max 480 px, JPEG quality 75 (about 30-60 KB).
 */
class PhotoService
{
    public const MAX_SIDE = 480;

    public const MAX_INPUT_BYTES = 5 * 1024 * 1024;   // what we accept before shrinking

    public const MAX_STORED_BYTES = 400 * 1024;       // when GD is not available

    /** From the app: base64 (optionally "data:image/jpeg;base64,...") */
    public function saveBase64(Student $student, string $base64): void
    {
        $base64 = preg_replace('/^data:image\/\w+;base64,/', '', trim($base64));
        $bytes = base64_decode($base64, true);

        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages(['photo' => 'The photo could not be read.']);
        }

        $this->save($student, $bytes);
    }

    /** From the web form */
    public function saveUpload(Student $student, UploadedFile $file): void
    {
        $this->save($student, (string) file_get_contents($file->getRealPath()));
    }

    public function delete(Student $student): void
    {
        $student->photo()->delete();
        $student->forceFill(['photo_updated_at' => null])->save();
    }

    protected function save(Student $student, string $bytes): void
    {
        if (strlen($bytes) > self::MAX_INPUT_BYTES) {
            throw ValidationException::withMessages(['photo' => 'The photo is too large (max 5 MB).']);
        }

        [$bytes, $mime] = $this->shrink($bytes);

        StudentPhoto::query()->updateOrCreate(
            ['student_id' => $student->id],
            ['mime' => $mime, 'size' => strlen($bytes), 'data' => base64_encode($bytes)],
        );

        $student->forceFill(['photo_updated_at' => now()])->save();
    }

    /** @return array{0: string, 1: string} [bytes, mime] */
    protected function shrink(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);

        if ($info === false || ! in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw ValidationException::withMessages(['photo' => 'The photo must be a JPEG, PNG or WebP image.']);
        }

        if (! function_exists('imagecreatefromstring')) {
            if (strlen($bytes) > self::MAX_STORED_BYTES) {
                throw ValidationException::withMessages(['photo' => 'The photo is too large (max 400 KB).']);
            }

            return [$bytes, $info['mime']];
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be read.']);
        }

        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $small = imagecreatetruecolor($newWidth, $newHeight);
        // White background for transparent PNGs
        imagefill($small, 0, 0, imagecolorallocate($small, 255, 255, 255));
        imagecopyresampled($small, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagejpeg($small, null, 75);
        $jpeg = (string) ob_get_clean();

        imagedestroy($image);
        imagedestroy($small);

        return [$jpeg, 'image/jpeg'];
    }
}
