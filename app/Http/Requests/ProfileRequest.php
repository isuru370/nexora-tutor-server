<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The tutor profile form (app JSON and web form). */
class ProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->filled('whatsapp')) {
            $merge['whatsapp'] = Phone::normalize($this->input('whatsapp')) ?? $this->input('whatsapp');
        }

        // Web form sends "Maths, Science" in one box
        foreach (['subjects', 'grades'] as $field) {
            if (is_string($this->input($field))) {
                $merge[$field] = array_values(array_filter(array_map('trim', explode(',', $this->input($field)))));
            }
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $owner = $this->user()->isOwner();

        return [
            'name' => ['required', 'string', 'max:150'],
            'business_name' => [$owner ? 'required' : 'prohibited', 'string', 'max:150'],
            'email' => [
                'required', 'email', 'max:150',
                Rule::unique('users', 'email')->ignore($this->user()->id),
            ],
            'whatsapp' => ['nullable', 'string', 'regex:/^947\d{8}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'town' => ['nullable', 'string', 'max:100'],
            'subjects' => [$owner ? 'required' : 'nullable', 'array', 'min:1', 'max:20'],
            'subjects.*' => ['string', 'max:100'],
            'grades' => ['nullable', 'array', 'max:20'],
            'grades.*' => ['string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'This email is used by another account.',
            'whatsapp.regex' => 'Enter a valid WhatsApp number, like 0771234567.',
            'subjects.required' => 'Add at least one subject you teach.',
            'subjects.min' => 'Add at least one subject you teach.',
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'full name', 'business_name' => 'class name'];
    }
}
