<?php

namespace App\Services\Classes;

use App\Models\ClassSession;
use App\Models\TutorClass;
use Illuminate\Database\Eloquent\Builder;

/** The same class queries for the API and the web panel. */
class ClassQuery
{
    /** @return Builder<TutorClass> */
    public static function list(): Builder
    {
        return self::detail()->latest('id');
    }

    /** @return Builder<TutorClass> */
    public static function detail(): Builder
    {
        return TutorClass::query()
            // Hidden categories (removed in an edit) are not shown; their history stays
            ->with([
                'grade',
                'subject',
                'categories' => fn ($q) => $q->where('is_active', true),
                'categories.schedules',
                'categories.feeOptions',
            ])
            ->withCount('sessions')
            ->withMin(['sessions as next_session_date' => fn ($q) => $q
                ->where('date', '>=', today()->toDateString())
                ->where('status', ClassSession::SCHEDULED),
            ], 'date');
    }
}
