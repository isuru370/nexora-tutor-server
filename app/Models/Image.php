<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Tutor images kept in MySQL: profile photo (owner = user) and class logo
 * (owner = tenant). Not tenant-scoped: always looked up by kind + owner.
 */
class Image extends Model
{
    public const USER_PHOTO = 'user_photo';
    public const LOGO = 'logo';

    protected $fillable = ['tenant_id', 'kind', 'owner_id', 'mime', 'size', 'data'];

    protected $hidden = ['data'];

    public static function for(string $kind, int $ownerId): ?self
    {
        return static::query()->where('kind', $kind)->where('owner_id', $ownerId)->first();
    }

    /** Changes when the image changes (?v= in the URL) */
    public function version(): int
    {
        return (int) $this->updated_at?->timestamp;
    }

    public function bytes(): string
    {
        return (string) base64_decode($this->getAttribute('data'));
    }
}
