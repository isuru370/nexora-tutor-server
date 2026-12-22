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

    /**
     * A month's expenses cannot be more than that month's income
     * (valid receipts). $ignoreId: the expense being changed.
     */
    public static function checkWithinIncome(string $date, float $amount, ?int $ignoreId = null): void
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $month = \Carbon\CarbonImmutable::createFromFormat('Y-m-d', substr($date, 0, 10), $tz)->startOfMonth();
        $next = $month->addMonth();

        // The tutor's income: the money taken, less the institute's share
        $receipts = Receipt::query()
            ->whereNull('cancelled_at')
            ->where('paid_at', '>=', $month->utc())
            ->where('paid_at', '<', $next->utc());
        $income = (float) (clone $receipts)->sum('total')
            - (float) ReceiptItem::query()->whereIn('receipt_id', $receipts->select('id'))->sum('institute_amount');

        $spent = (float) self::query()
            ->whereOnDay('date', '>=', $month->toDateString())
            ->whereOnDay('date', '<', $next->toDateString())
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->sum('amount');

        if ($spent + $amount > $income + 0.009) {
            $left = max(0, $income - $spent);
            $rs = fn ($v) => 'Rs. '.number_format($v, 2);

            throw \Illuminate\Validation\ValidationException::withMessages([
                'amount' => 'Expenses cannot be more than the income of '.$month->format('F Y').'. '
                    .'Income '.$rs($income).', already spent '.$rs($spent).': you can add up to '.$rs($left).'.',
            ]);
        }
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
