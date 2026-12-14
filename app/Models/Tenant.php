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

    // Nexora approval
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const SUSPENDED = 'suspended';

    // SMS sender name request
    public const SENDER_NONE = 'none';
    public const SENDER_PAYMENT = 'payment';      // accepted the prices, receipt not sent yet

    public const SENDER_REQUESTED = 'requested';  // receipt sent, Nexora is checking
    public const SENDER_APPROVED = 'approved';
    public const SENDER_REJECTED = 'rejected';

    protected $fillable = [
        'name',
        'subject',
        'address',
        'town',
        'profile_subjects',
        'profile_grades',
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
            'profile_subjects' => 'array',
            'profile_grades' => 'array',
            'profile_completed_at' => 'datetime',
            'approved_at' => 'datetime',
            'profile_updated_at' => 'datetime',
            'sms_sender_requested_at' => 'datetime',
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

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    /** Onboarding is done once the teacher has given a business name */
    public function isOnboarded(): bool
    {
        return filled($this->name);
    }
}
