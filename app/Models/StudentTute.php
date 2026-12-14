<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A month's tute given to a student for a category. */
class StudentTute extends Model
{
    use BelongsToTenant;

    protected $fillable = ['student_id', 'class_category_id', 'month', 'receipt_id', 'given_by'];

    protected function casts(): array
    {
        return ['month' => 'date'];
    }
}
