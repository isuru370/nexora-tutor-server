<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student in one class category, with the fee option (or a free card). */
class Enrollment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'client_uuid', 'student_id', 'tutor_class_id', 'class_category_id', 'fee_option_id', 'free_card', 'fee_from', 'was_free', 'is_active', 'added_by',
    ];

    protected function casts(): array
    {
        return ['free_card' => 'boolean', 'was_free' => 'boolean', 'fee_from' => 'date', 'is_active' => 'boolean'];
    }

    /**
     * Free on this class day ("2027-01-09") or month ("2027-01")? Before the
     * last fee change the old setting counts.
     */
    public function freeOn(string $dayOrMonth): bool
    {
        if (! $this->fee_from) {
            return (bool) $this->free_card;
        }
        $from = strlen($dayOrMonth) === 7 ? $this->fee_from->format('Y-m') : $this->fee_from->toDateString();

        return $dayOrMonth < $from ? (bool) $this->was_free : (bool) $this->free_card;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function tutorClass(): BelongsTo
    {
        return $this->belongsTo(TutorClass::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassCategory::class, 'class_category_id');
    }

    public function feeOption(): BelongsTo
    {
        return $this->belongsTo(FeeOption::class);
    }

    public function toApi(): array
    {
        $this->loadMissing('tutorClass', 'category', 'feeOption');

        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'student_id' => $this->student_id,
            'class_id' => $this->tutor_class_id,
            'class_name' => $this->tutorClass?->name,
            'category_id' => $this->class_category_id,
            'category_name' => $this->category?->name,
            'fee_option_id' => $this->fee_option_id,
            'fee_option_name' => $this->feeOption?->name,
            'amount' => $this->free_card ? 0.0 : (float) ($this->feeOption?->amount ?? 0),
            'free_card' => $this->free_card,
            // The last fee change (null = never changed)
            'fee_from' => $this->fee_from?->toDateString(),
        ];
    }
}
