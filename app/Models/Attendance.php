<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student present on a class day. */
class Attendance extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'client_uuid', 'student_id', 'class_session_id', 'tutor_class_id', 'class_category_id', 'enrollment_id',
        'marked_at', 'method', 'offline', 'sms_status', 'marked_by',
    ];

    protected function casts(): array
    {
        return ['marked_at' => 'datetime', 'offline' => 'boolean'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
