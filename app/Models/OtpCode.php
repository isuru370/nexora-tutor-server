<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class OtpCode extends Model
{
    use Prunable;

    protected $fillable = [
        'mobile',
        'code_hash',
        'purpose',
        'attempts',
        'expires_at',
        'used_at',
        'ip_address',
    ];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /** Deleted by the daily model:prune (routes/console.php) */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(7));
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
