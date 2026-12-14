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

    protected $fillable = ['receipt_id', 'student_id', 'kind', 'admission_id', 'enrollment_id', 'class_category_id', 'fee_month', 'class_session_id', 'item_key', 'description', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'fee_month' => 'date'];
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }
}
