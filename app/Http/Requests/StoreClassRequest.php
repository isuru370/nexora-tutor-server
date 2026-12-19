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
 *     "start_month": "2027-01", "end_month": "2027-12",
 *     "schedules": [                        (one or more days a week)
 *       {"day_of_week": 6, "start_time": "08:00", "end_time": "10:00", "hall": null},
 *       {"day_of_week": 3, "start_time": "16:00", "end_time": "18:00", "hall": "Hall A"}
 *     ],
 *     "fee_options": [{"name": "Normal", "amount": 2000, "is_default": true}, ...]
 *   }]
 * }
 *
 * The old shape (day_of_week / start_time / end_time / hall on the
 * category) is still accepted and treated as one schedule.
 */
class StoreClassRequest extends FormRequest
{
    public const MAX_MONTHS = 24;

    public const MAX_DAYS = 7;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $categories = $this->input('categories');

        if (! is_array($categories)) {
            return;
        }

        foreach ($categories as $i => $category) {
            if (is_array($category) && ! isset($category['schedules']) && isset($category['day_of_week'])) {
                $categories[$i]['schedules'] = [[
                    'day_of_week' => $category['day_of_week'],
                    'start_time' => $category['start_time'] ?? null,
                    'end_time' => $category['end_time'] ?? null,
                    'hall' => $category['hall'] ?? null,
                ]];
            }
        }

        $this->merge(['categories' => $categories]);
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:50'],
            'subject' => ['nullable', 'string', 'max:100'],
            // The tutor's share of class fees when an institute keeps part (empty = 100)
            'tutor_percent' => ['nullable', 'numeric', 'min:1', 'max:100'],

            'categories' => ['required', 'array', 'min:1', 'max:10'],
            'categories.*.name' => ['required', 'string', 'max:100'],
            'categories.*.fee_type' => ['required', Rule::in(ClassCategory::FEE_TYPES)],
            'categories.*.start_month' => ['required', 'date_format:Y-m'],
            'categories.*.end_month' => ['required', 'date_format:Y-m'],

            'categories.*.schedules' => ['required', 'array', 'min:1', 'max:'.self::MAX_DAYS],
            'categories.*.schedules.*.day_of_week' => ['required', 'integer', 'between:1,7'],
            'categories.*.schedules.*.start_time' => ['required', 'date_format:H:i'],
            'categories.*.schedules.*.end_time' => ['required', 'date_format:H:i'],
            'categories.*.schedules.*.hall' => ['nullable', 'string', 'max:100'],

            'categories.*.fee_options' => ['required', 'array', 'min:1', 'max:10'],
            'categories.*.fee_options.*.name' => ['required', 'string', 'max:100'],
            'categories.*.fee_options.*.amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'categories.*.fee_options.*.is_default' => ['nullable', 'boolean'],
        ];
    }

    /** Times, days and months that only make sense together */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('categories', []) as $i => $category) {
                    $this->checkSchedules($validator, $i, (array) ($category['schedules'] ?? []));
                    $this->checkMonths($validator, $i, $category);
                }
            },
        ];
    }

    private function checkSchedules(Validator $validator, int|string $i, array $schedules): void
    {
        $seen = [];

        foreach ($schedules as $j => $schedule) {
            $day = $schedule['day_of_week'] ?? null;
            $start = $schedule['start_time'] ?? null;
            $end = $schedule['end_time'] ?? null;

            if (! is_string($start) || ! is_string($end)) {
                continue;
            }

            if ($end <= $start) {
                $validator->errors()->add("categories.$i.schedules.$j.end_time", 'The end time must be after the start time.');
                continue;
            }

            // Same day twice is fine (morning + evening), but not at the same time
            foreach ($seen as [$otherDay, $otherStart, $otherEnd]) {
                if ((string) $otherDay === (string) $day && $start < $otherEnd && $otherStart < $end) {
                    $validator->errors()->add("categories.$i.schedules.$j.start_time", 'This time overlaps another time on the same day.');
                    break;
                }
            }

            $seen[] = [$day, $start, $end];
        }
    }

    private function checkMonths(Validator $validator, int|string $i, array $category): void
    {
        $from = $this->month($category['start_month'] ?? null);
        $to = $this->month($category['end_month'] ?? null);

        if (! $from || ! $to) {
            return;
        }

        if ($to->lt($from)) {
            $validator->errors()->add("categories.$i.end_month", 'The end month must be the same as or after the start month.');
        } elseif ($from->diffInMonths($to) >= self::MAX_MONTHS) {
            $validator->errors()->add("categories.$i.end_month", 'A class can run for up to '.self::MAX_MONTHS.' months.');
        }
    }

    public function attributes(): array
    {
        return [
            'categories.*.name' => 'category name',
            'categories.*.fee_type' => 'fee type',
            'categories.*.start_month' => 'start month',
            'categories.*.end_month' => 'end month',
            'categories.*.schedules' => 'days',
            'categories.*.schedules.*.day_of_week' => 'day',
            'categories.*.schedules.*.start_time' => 'start time',
            'categories.*.schedules.*.end_time' => 'end time',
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
