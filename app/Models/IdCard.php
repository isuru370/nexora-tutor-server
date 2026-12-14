<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A downloaded card number (ST001). Free until a student gets it. */
class IdCard extends Model
{
    use BelongsToTenant;

    protected $fillable = ['number', 'sequence', 'student_id', 'printed_at', 'print_count', 'disabled_at', 'disabled_reason'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'printed_at' => 'datetime',
            'print_count' => 'integer',
            'disabled_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
