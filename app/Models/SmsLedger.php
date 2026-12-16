<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One change of a tutor's SMS balance. Not tenant-scoped (written by the services). */
class SmsLedger extends Model
{
    public const TOPUP = 'topup';
    public const SEND = 'send';
    public const REFUND = 'refund';
    public const ADJUST = 'adjust';

    protected $table = 'sms_ledger';

    public const UPDATED_AT = null;

    protected $fillable = ['tenant_id', 'type', 'sms', 'balance', 'what', 'reference', 'rate', 'cost', 'user_id'];

    protected function casts(): array
    {
        return ['sms' => 'integer', 'balance' => 'integer', 'rate' => 'decimal:2', 'cost' => 'decimal:2'];
    }
}
