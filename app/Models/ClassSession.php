<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One class day (generated weekly for each category). */
class ClassSession extends Model
{
    use BelongsToTenant;

    public const SCHEDULED = 'scheduled';
    public const CANCELLED = 'cancelled';

    /** Closed by itself 2 hours after the class with attendance */
    public const COMPLETED = 'completed';

    /** Hours after the end before a day closes by itself */
    public const CLOSE_AFTER_HOURS = 2;

    protected $fillable = [
        'tutor_class_id',
        'class_category_id',
        'class_schedule_id',
        'date',
        'start_time',
        'end_time',
        'hall',
        'status',
        'note',
        'is_extra',
        'cancelled_at',
        'completed_at',
        'auto_cancelled',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_extra' => 'boolean',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
            'auto_cancelled' => 'boolean',
        ];
    }

    public function tutorClass(): BelongsTo
    {
        return $this->belongsTo(TutorClass::class);
    }

    /** Today in Sri Lanka (Y-m-d). Days before it cannot be changed. */
    public static function today(): string
    {
        return now(config('services.nexora.timezone', 'Asia/Colombo'))->toDateString();
    }

    /** Today or later: can be edited / cancelled */
    public function isEditable(): bool
    {
        // A closed day (completed / cancelled with no attendance) stays as it is
        if ($this->status === self::COMPLETED || $this->auto_cancelled) {
            return false;
        }

        return $this->date->toDateString() >= self::today();
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'class_id' => $this->tutor_class_id,
            'class_name' => $this->tutorClass?->name,
            'category_id' => $this->class_category_id,
            'category_name' => $this->category?->name,
            'date' => $this->date->toDateString(),
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'hall' => $this->hall,
            'status' => $this->status,
            'note' => $this->note,
            'is_extra' => $this->is_extra,
            'auto_cancelled' => (bool) $this->auto_cancelled,
            'editable' => $this->isEditable(),
        ];
    }

    public function attendances(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** Per-day class fees paid for this day */
    public function receiptItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReceiptItem::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ClassCategory::class, 'class_category_id');
    }
}
