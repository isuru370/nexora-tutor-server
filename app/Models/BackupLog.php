<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A database backup (not a tenant table: one for the whole system) */
class BackupLog extends Model
{
    protected $fillable = ['status', 'file_name', 'size', 'drive_file_id', 'removed', 'message', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'completed_at' => 'datetime', 'size' => 'integer', 'removed' => 'integer'];
    }
}
