<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A teacher's class, e.g. "Grade 11 Maths" ("class" is a PHP keyword). */
class TutorClass extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'client_uuid',
        'name',
        'grade',
        'subject',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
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
