<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Money spent by the tutor (taken off the income in reports). */
class Expense extends Model
{
    use BelongsToTenant, SoftDeletes;

    /** Shown first in the list; the tutor can type any other */
    public const CATEGORIES = ['Hall rent', 'Printing & tutes', 'Staff salary', 'Transport', 'Electricity & water', 'Advertising', 'Stationery', 'Other'];

    protected $fillable = ['date', 'category', 'description', 'amount', 'payment_method', 'added_by'];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'decimal:2'];
    }

    public static function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'payment_method' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Payments\ClassFeeService::METHODS))],
        ];
    }

    /** The tutor's own names + the usual ones */
    public static function categoryNames(): array
    {
        return collect(self::CATEGORIES)
            ->merge(self::query()->distinct()->orderBy('category')->pluck('category'))
            ->unique()->values()->all();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date->toDateString(),
            'category' => $this->category,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'payment_method' => $this->payment_method,
        ];
    }
}
