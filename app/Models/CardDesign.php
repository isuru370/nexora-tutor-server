<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tutor's card design, set by the super admin.
 * Positions are in millimetres from the top-left corner of the card.
 * Not tenant-scoped: only the super admin pages use it, by tenant_id.
 */
class CardDesign extends Model
{
    public const DEFAULT_LAYOUT = [
        'qr' => ['x' => 55.6, 'y' => 14.0, 'size' => 26.0],
        'number' => ['x' => 55.6, 'y' => 42.0, 'width' => 26.0, 'font' => 3.6, 'color' => '#13334C', 'bold' => true, 'align' => 'center'],
    ];

    protected $fillable = ['tenant_id', 'width_mm', 'height_mm', 'background_mime', 'background', 'layout', 'updated_by'];

    protected $hidden = ['background'];

    protected function casts(): array
    {
        return [
            'width_mm' => 'float',
            'height_mm' => 'float',
            'layout' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Saved layout on top of the defaults */
    public function fullLayout(): array
    {
        return array_replace_recursive(self::DEFAULT_LAYOUT, (array) $this->layout);
    }

    public function backgroundDataUrl(): ?string
    {
        if (! $this->background) {
            return null;
        }

        return 'data:'.$this->background_mime.';base64,'.$this->background;
    }
}
