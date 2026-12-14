<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A lost / damaged card replaced: old -> new, why, and the fee receipt. */
class CardReplacement extends Model
{
    use BelongsToTenant;

    public const REASONS = ['lost', 'damaged', 'stolen', 'other'];

    protected $fillable = ['client_uuid', 'student_id', 'old_card', 'new_card', 'reason', 'note', 'receipt_id', 'replaced_by'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }
}
