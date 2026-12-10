<?php

namespace App\Http\Requests;

use App\Models\ClassCategory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One request for the whole class page (mobile app JSON and web form):
 *
 * {
 *   "client_uuid": "...",                 (app only, for offline)
 *   "name": "Grade 11 Maths", "grade": "11", "subject": "Maths",
 *   "categories": [{
 *     "name": "Theory", "fee_type": "monthly",
 *     "day_of_week": 6, "start_time": "08:00", "end_time": "10:00",
 *     "start_month": "2027-01", "end_month": "2027-12", "hall": null,
 *     "fee_options": [{"name": "Normal", "amount": 2000, "is_default": true}, ...]
 *   }]
 * }
 */
class StoreClassRequest extends FormRequest
{
    public const MAX_MONTHS = 24;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:50'],
            'subject' => ['nullable', 'string', 'max:100'],

            'categories' => ['required', 'array', 'min:1', 'max:10'],
            'categories.*.name' => ['required', 'string', 'max:100'],
            'categories.*.fee_type' => ['required', Rule::in(ClassCategory::FEE_TYPES)],
            'categories.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'categories.*.start_time' => ['required', 'date_format:H:i'],
            'categories.*.end_time' => ['required', 'date_format:H:i'],
            'categories.*.start_month' => ['required', 'date_format:Y-m'],
            'categories.*.end_month' => ['required', 'date_format:Y-m'],
            'categories.*.hall' => ['nullable', 'string', 'max:100'],

            'categories.*.fee_options' => ['required', 'array', 'min:1', 'max:10'],
            'categories.*.fee_options.*.name' => ['required', 'string', 'max:100'],
            'categories.*.fee_options.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'categories.*.fee_options.*.is_default' => ['nullable', 'boolean'],
        ];
    }

    /** Times and months that only make sense together */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('categories', []) as $i => $category) {
                    $start = $category['start_time'] ?? null;
                    $end = $category['end_time'] ?? null;

                    if (is_string($start) && is_string($end) && $end <= $start) {
                        $validator->errors()->add("categories.$i.end_time", 'The end time must be after the start time.');
                    }

                    $from = $this->month($category['start_month'] ?? null);
                    $to = $this->month($category['end_month'] ?? null);

                    if ($from && $to) {
                        if ($to->lt($from)) {
                            $validator->errors()->add("categories.$i.end_month", 'The end month must be the same as or after the start month.');
                        } elseif ($from->diffInMonths($to) >= self::MAX_MONTHS) {
                            $validator->errors()->add("categories.$i.end_month", 'A class can run for up to '.self::MAX_MONTHS.' months.');
                        }
                    }
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'categories.*.name' => 'category name',
            'categories.*.fee_type' => 'fee type',
            'categories.*.day_of_week' => 'day',
            'categories.*.start_time' => 'start time',
            'categories.*.end_time' => 'end time',
            'categories.*.start_month' => 'start month',
            'categories.*.end_month' => 'end month',
            'categories.*.fee_options' => 'fee options',
            'categories.*.fee_options.*.name' => 'fee option name',
            'categories.*.fee_options.*.amount' => 'fee amount',
        ];
    }

    private function month(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}$/', $value)) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m', $value) ?: null;
    }
}
