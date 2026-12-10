<?php

namespace App\Http\Requests;

use App\Models\Student;
use App\Services\Cards\CardService;
use App\Support\CardNumber;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add / edit a student (app and web).
 *
 * Phone quick form: card_number, initial_name, gender, grade, guardian_mobile, photo
 * Web adds:         full_name, birthday, school, student_mobile, whatsapp_mobile,
 *                   email, nic, address, guardian_name, guardian_nic, note
 *
 * photo: base64 JPEG/PNG from the app, or an uploaded file from the web.
 */
class StudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('card_number')) {
            $merge['card_number'] = CardNumber::normalize($this->input('card_number'));
        }

        foreach (['guardian_mobile', 'student_mobile', 'whatsapp_mobile'] as $field) {
            if (filled($this->input($field))) {
                // Keep the typed value when it is not a valid number, so the error shows
                $merge[$field] = Phone::normalize($this->input($field)) ?? $this->input($field);
            }
        }

        if ($this->filled('gender')) {
            $merge['gender'] = strtolower((string) $this->input('gender'));
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        // Editing: this student. Phone sending the same new student again
        // (lost connection): the one already made from that client_uuid.
        $studentId = $this->route('student')
            ?? ($this->filled('client_uuid')
                ? Student::query()->where('client_uuid', $this->input('client_uuid'))->value('id')
                : null);
        $mobile = ['regex:/^947\d{8}$/'];

        return [
            'client_uuid' => ['nullable', 'uuid'],
            // Only a card made for this teacher, free (or already this student's).
            // Editing never changes the card: use Replace card.
            'card_number' => $this->route('student')
                ? ['prohibited']
                : [
                    'required', 'string', 'max:50',
                    function (string $attribute, mixed $value, \Closure $fail) use ($studentId) {
                        if ($problem = app(CardService::class)->problem($value, $studentId)) {
                            $fail($problem);
                        }
                    },
                ],
            'initial_name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::in(Student::GENDERS)],
            'grade' => ['nullable', 'string', 'max:50'],
            'guardian_mobile' => ['required', 'string', ...$mobile],

            'full_name' => ['nullable', 'string', 'max:150'],
            'birthday' => ['nullable', 'date', 'before:today'],
            'school' => ['nullable', 'string', 'max:150'],
            'student_mobile' => ['nullable', 'string', ...$mobile],
            'whatsapp_mobile' => ['nullable', 'string', ...$mobile],
            'email' => ['nullable', 'email', 'max:150'],
            'nic' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'guardian_nic' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:1000'],

            'photo' => ['nullable'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $photo = $this->file('photo');

                if ($photo && (! $photo->isValid() || ! str_starts_with((string) $photo->getMimeType(), 'image/'))) {
                    $validator->errors()->add('photo', 'The photo must be an image.');
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'card_number.prohibited' => 'The card cannot be changed here. Use Replace card.',
            'guardian_mobile.regex' => 'Enter a valid mobile number, like 0771234567.',
            'student_mobile.regex' => 'Enter a valid mobile number, like 0771234567.',
            'whatsapp_mobile.regex' => 'Enter a valid mobile number, like 0771234567.',
        ];
    }

    public function attributes(): array
    {
        return [
            'initial_name' => 'name with initials',
            'guardian_mobile' => 'parent mobile number',
        ];
    }
}
