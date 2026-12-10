<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A teacher's own category name: Theory, Revision, Group class ... */
class CategoryType extends Model
{
    use BelongsToTenant;

    /** Every new teacher starts with these (they can add more or remove them) */
    public const DEFAULTS = ['Theory', 'Revision', 'Paper class'];

    protected $fillable = ['name', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /** The current teacher's list; makes the defaults the first time */
    public static function forCurrentTenant(): \Illuminate\Database\Eloquent\Collection
    {
        if (! static::query()->exists()) {
            foreach (self::DEFAULTS as $i => $name) {
                static::query()->firstOrCreate(['name' => $name], ['sort_order' => $i]);
            }
        }

        return static::query()->orderBy('sort_order')->orderBy('name')->get();
    }

    /** "Group class" -> the row (made if new). Name match ignores case. */
    public static function findOrMake(string $name): self
    {
        $name = trim($name);

        return static::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? static::query()->create([
                'name' => $name,
                'sort_order' => (int) static::query()->max('sort_order') + 1,
            ]);
    }
}
