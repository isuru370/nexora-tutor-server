<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A teacher's grade list (11, 10, A/L ...), made the first time it is used. */
class Grade extends Model
{
    use BelongsToTenant;

    protected $fillable = ['name', 'sort_order'];
}
