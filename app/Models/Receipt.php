<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One payment: RCE-00001 (the tutor's own series).
 * Cancelled receipts stay in the DB but are not income.
 */
class Receipt extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'student_id', 'client_uuid', 'sequence', 'receipt_no', 'offline_receipt_no', 'total', 'payment_method', 'reference_no',
        'paid_at', 'received_by', 'sms_status', 'cancelled_at', 'cancel_reason', 'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Income: not cancelled */
    public function scopeValid($query)
    {
        return $query->whereNull('cancelled_at');
    }
}
