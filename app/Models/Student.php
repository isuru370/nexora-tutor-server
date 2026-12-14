<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A teacher's student. card_number is the number on the printed QR card. */
class Student extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const GENDERS = ['male', 'female'];

    protected $fillable = [
        'client_uuid',
        'card_number',
        'initial_name',
        'gender',
        'grade_id',
        'guardian_mobile',
        'full_name',
        'birthday',
        'school',
        'student_mobile',
        'whatsapp_mobile',
        'email',
        'nic',
        'address',
        'guardian_name',
        'guardian_nic',
        'note',
        'is_active',
        'photo_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'is_active' => 'boolean',
            'photo_updated_at' => 'datetime',
        ];
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function enrollments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function photo(): HasOne
    {
        return $this->hasOne(StudentPhoto::class);
    }

    public function hasPhoto(): bool
    {
        return $this->photo_updated_at !== null;
    }
}
