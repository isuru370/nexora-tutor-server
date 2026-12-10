<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Theory / Revision / Paper ... with its own schedule and fee options. */
class ClassCategory extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const FEE_MONTHLY = 'monthly';
    public const FEE_WEEKLY = 'weekly';

    public const FEE_TYPES = [self::FEE_MONTHLY, self::FEE_WEEKLY];

    protected $fillable = [
        'category_type_id',
        'name',
        'fee_type',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function tutorClass(): BelongsTo
    {
        return $this->belongsTo(TutorClass::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(CategoryType::class, 'category_type_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class)->orderBy('day_of_week');
    }

    /** The app / web form use one schedule per category for now */
    public function firstSchedule(): ?ClassSchedule
    {
        return $this->schedules->sortBy('id')->first();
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
