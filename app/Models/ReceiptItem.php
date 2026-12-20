<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing paid on a receipt (an admission now, class fees later). */
class ReceiptItem extends Model
{
    use BelongsToTenant;

    public const ADMISSION = 'admission';
    public const CLASS_FEE = 'class_fee';
    public const CARD_REPLACE = 'card_replace';

    protected $fillable = ['receipt_id', 'student_id', 'kind', 'admission_id', 'enrollment_id', 'class_category_id', 'fee_month', 'class_session_id', 'item_key', 'description', 'amount', 'tutor_amount', 'institute_amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'tutor_amount' => 'decimal:2', 'institute_amount' => 'decimal:2', 'fee_month' => 'date'];
    }

    /**
     * The split is fixed when the item is saved: class fees use the class's
     * tutor % now; admission and card fees are 100% the tutor's.
     */
    protected static function booted(): void
    {
        static::creating(function (ReceiptItem $item) {
            if ($item->tutor_amount !== null) {
                return;
            }
            $percent = 100.0;
            if ($item->kind === self::CLASS_FEE && $item->class_category_id) {
                $percent = (float) (ClassCategory::query()->withoutGlobalScopes()->with(['tutorClass' => fn ($q) => $q->withoutGlobalScopes()->withTrashed()])
                    ->find($item->class_category_id)?->tutorClass?->tutor_percent ?? 100);
            }
            [$tutor, $institute] = self::split((float) $item->amount, $percent);
            $item->tutor_amount = $tutor;
            $item->institute_amount = $institute;
        });
    }

    /**
     * Rs 1000 at 80% = [800, 200]. The institute share is rounded to cents,
     * the tutor gets the rest (the two always add up to the amount).
     *
     * @return array{0: float, 1: float}
     */
    public static function split(float $amount, float $tutorPercent): array
    {
        $tutorPercent = max(0, min(100, $tutorPercent));
        $institute = round($amount * (100 - $tutorPercent) / 100, 2);

        return [round($amount - $institute, 2), $institute];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }
}
