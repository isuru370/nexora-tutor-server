<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A tutor's admission item: "Admission fee 500", "Card fee 200" ... */
class Admission extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'amount', 'is_active', 'sort_order'];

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
            'is_active' => $this->is_active,
        ];
    }
}
