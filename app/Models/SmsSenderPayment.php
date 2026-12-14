<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bank receipt for the SMS sender ID fee. Not tenant-scoped: the tutor
 * side always filters by tenant_id, the admin sees all.
 */
class SmsSenderPayment extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    protected $fillable = [
        'tenant_id', 'sender_name', 'amount', 'receipt_mime', 'receipt', 'receipt_bytes',
        'status', 'note', 'uploaded_by', 'reviewed_by', 'reviewed_at',
    ];

    /** The base64 receipt is big: only load it when showing it */
    protected $hidden = ['receipt'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'reviewed_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPdf(): bool
    {
        return $this->receipt_mime === 'application/pdf';
    }

    public function bytes(): string
    {
        return base64_decode((string) $this->receipt);
    }

    /** Lists: every column but the big receipt */
    public function scopeWithoutReceipt($query)
    {
        return $query->select([
            'id', 'tenant_id', 'sender_name', 'amount', 'receipt_mime', 'receipt_bytes', 'status', 'note',
            'uploaded_by', 'reviewed_by', 'reviewed_at', 'created_at', 'updated_at',
        ]);
    }
}
