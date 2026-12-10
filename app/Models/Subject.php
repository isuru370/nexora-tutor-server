<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A teacher's subject list (Maths, Science ...), made the first time it is used. */
class Subject extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name'];
}
