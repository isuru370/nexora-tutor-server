<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One teacher's business. Every business table has tenant_id and uses
 * the BelongsToTenant trait, so one teacher never sees another's data.
 */
class Tenant extends Model
{
    use SoftDeletes;

    public const TRIAL_DAYS = 30;

    protected $fillable = [
        'name',
        'subject',
        'card_prefix',
        'last_card_number',
        'plan',
        'trial_ends_at',
        'sms_balance',
        'settings',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'date',
            'settings' => 'array',
            'is_active' => 'boolean',
            'sms_balance' => 'integer',
            'last_card_number' => 'integer',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function owner(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(User::class)->where('role', User::ROLE_OWNER)->oldestOfMany();
    }

    public function cardDesign(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CardDesign::class);
    }

    /** Onboarding is done once the teacher has given a business name */
    public function isOnboarded(): bool
    {
        return filled($this->name);
    }
}
