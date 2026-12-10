<?php

namespace App\Services\Students;

use App\Models\Grade;
use App\Models\Student;
use App\Services\Cards\CardService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Add / edit students (the app and the web use the same code). */
class StudentService
{
    public const DETAIL_FIELDS = [
        'card_number', 'initial_name', 'gender', 'guardian_mobile',
        'full_name', 'birthday', 'school', 'student_mobile', 'whatsapp_mobile',
        'email', 'nic', 'address', 'guardian_name', 'guardian_nic', 'note',
    ];

    public function __construct(
        protected PhotoService $photos,
        protected CardService $cards,
    ) {
    }

    /**
     * @param  array  $data  validated by StudentRequest
     * @param  UploadedFile|string|null  $photo  web upload or app base64
     */
    public function create(array $data, UploadedFile|string|null $photo = null): Student
    {
        // Sent again by the phone after a lost connection: return the first one
        if (! empty($data['client_uuid'])) {
            $existing = Student::query()->where('client_uuid', $data['client_uuid'])->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($data, $photo) {
            $student = Student::create(
                $this->details($data) + ['client_uuid' => $data['client_uuid'] ?? null]
            );

            $this->cards->assign($student);
            $this->savePhoto($student, $photo);

            return $student;
        });
    }

    public function update(Student $student, array $data, UploadedFile|string|null $photo = null): Student
    {
        // The card only changes through Replace card
        unset($data['card_number']);

        return DB::transaction(function () use ($student, $data, $photo) {
            $student->update($this->details($data));

            if (! empty($data['remove_photo'])) {
                $this->photos->delete($student);
            }

            $this->savePhoto($student, $photo);

            return $student;
        });
    }

    protected function details(array $data): array
    {
        $details = [];

        foreach (self::DETAIL_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $details[$field] = filled($data[$field]) ? $data[$field] : null;
            }
        }

        if (array_key_exists('grade', $data)) {
            $name = trim((string) $data['grade']);
            $details['grade_id'] = $name === '' ? null : Grade::query()->firstOrCreate(['name' => $name])->id;
        }

        return $details;
    }

    protected function savePhoto(Student $student, UploadedFile|string|null $photo): void
    {
        if ($photo instanceof UploadedFile) {
            $this->photos->saveUpload($student, $photo);
        } elseif (is_string($photo) && $photo !== '') {
            $this->photos->saveBase64($student, $photo);
        }
    }
}
