<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A person who logs in with their mobile number (OTP, no password).
 * Users are not tenant-scoped by the global scope: login has to find the
 * user before the tenant is known.
 */
class User extends Authenticatable
{
    use HasApiTokens, Notifiable, SoftDeletes;

    public const ROLE_OWNER = 'owner';
    public const ROLE_ASSISTANT = 'assistant';

    protected $fillable = [
        'tenant_id',
        'name',
        'mobile',
        'email',
        'whatsapp',
        'role',
        'is_active',
        'mobile_verified_at',
        'last_login_at',
    ];

    protected $hidden = [
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_super_admin' => 'boolean',
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** NexoraIT staff: /admin pages (never mass assignable) */
    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_super_admin;
    }

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }
}
