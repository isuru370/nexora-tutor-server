<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A tutor's admission item: "Admission fee 500", "Card fee 200" ... */
class Admission extends Model
{
    use BelongsToTenant;

    /** Shown in the new student popup */
    public const NEW_STUDENT = 'new_student';

    /** Shown on the Replace card page */
    public const CARD_REPLACE = 'card_replace';

    public const TYPES = [self::NEW_STUDENT, self::CARD_REPLACE];

    protected $fillable = ['name', 'amount', 'type', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function itemKey(): string
    {
        return 'admission:'.$this->id;
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'amount' => (float) $this->amount,
            'type' => $this->type ?? self::NEW_STUDENT,
            'is_active' => $this->is_active,
        ];
    }
}
