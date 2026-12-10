<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Theory / Revision / Paper ... with its own day, time, months and fees. */
class ClassCategory extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const FEE_MONTHLY = 'monthly';
    public const FEE_WEEKLY = 'weekly';

    public const FEE_TYPES = [self::FEE_MONTHLY, self::FEE_WEEKLY];

    protected $fillable = [
        'name',
        'fee_type',
        'day_of_week',
        'start_time',
        'end_time',
        'start_month',
        'end_month',
        'hall',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'start_month' => 'date',
            'end_month' => 'date',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function tutorClass(): BelongsTo
    {
        return $this->belongsTo(TutorClass::class);
    }

    public function feeOptions(): HasMany
    {
        return $this->hasMany(FeeOption::class)->orderBy('sort_order');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }
}
