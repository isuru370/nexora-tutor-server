<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** The photo bytes (base64) in the database. Loaded only when the photo is shown. */
class StudentPhoto extends Model
{
    use BelongsToTenant;

    protected $fillable = ['student_id', 'mime', 'size', 'data'];

    protected $hidden = ['data'];
}
