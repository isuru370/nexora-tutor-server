<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** When a category meets: Saturday 08:00-10:00, Jan-Dec 2027, Hall A. */
class ClassSchedule extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'day_of_week',
        'start_time',
        'end_time',
        'start_month',
        'end_month',
        'hall',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'start_month' => 'date',
            'end_month' => 'date',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassCategory::class, 'class_category_id');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }
}
