<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One class day (generated weekly for each category). */
class ClassSession extends Model
{
    use BelongsToTenant;

    public const SCHEDULED = 'scheduled';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'tutor_class_id',
        'class_category_id',
        'class_schedule_id',
        'date',
        'start_time',
        'end_time',
        'hall',
        'status',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassCategory::class, 'class_category_id');
    }
}
