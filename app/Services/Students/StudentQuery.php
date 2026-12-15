<?php

namespace App\Services\Students;

use App\Models\Student;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;

/** Student search for the API and the web panel. */
class StudentQuery
{
    /** @return Builder<Student> */
    /** $status: active | inactive | null (all) */
    public static function search(?string $search = null, ?string $grade = null, ?string $status = null): Builder
    {
        $query = Student::query()->with('grade')->orderBy('initial_name')
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false));

        $search = trim((string) $search);
        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
            $mobile = Phone::normalize($search);

            $query->where(function (Builder $q) use ($like, $search, $mobile) {
                $q->where('initial_name', 'like', $like)
                    ->orWhere('full_name', 'like', $like)
                    ->orWhere('card_number', 'like', '%'.strtoupper($search).'%');

                if ($mobile) {
                    $q->orWhere('guardian_mobile', $mobile);
                }
            });
        }

        if (filled($grade)) {
            $query->whereHas('grade', fn (Builder $q) => $q->where('name', $grade));
        }

        return $query;
    }
}
