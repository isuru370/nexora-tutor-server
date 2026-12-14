<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A warning / message from Nexora to a tutor. Shown in the app and on
 * the web until the tutor closes it. Not tenant-scoped: always by tenant_id.
 */
class TutorNotice extends Model
{
    public const WARNING = 'warning';
    public const INFO = 'info';

    protected $fillable = ['tenant_id', 'level', 'message', 'sms_sent', 'sent_by', 'read_at'];

    protected function casts(): array
    {
        return ['sms_sent' => 'boolean', 'read_at' => 'datetime'];
    }

    public static function unreadFor(int $tenantId)
    {
        return static::query()->where('tenant_id', $tenantId)->whereNull('read_at')->latest('id')->get();
    }
}
