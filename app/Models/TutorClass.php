<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A teacher's class, e.g. "Grade 11 Maths" ("class" is a PHP keyword). */
class TutorClass extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'client_uuid',
        'name',
        'grade_id',
        'subject_id',
        'tutor_percent',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'tutor_percent' => 'float',
        ];
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(ClassCategory::class)->orderBy('sort_order');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }
}
