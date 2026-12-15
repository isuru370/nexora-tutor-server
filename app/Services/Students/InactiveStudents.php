<?php

namespace App\Services\Students;

use App\Models\Student;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A student who did not come for 60 days becomes inactive (not deleted):
 *   - the tutor has "Inactive after 60 days" on (Settings, on by default)
 *   - the student joined more than 60 days ago
 *   - in those 60 days one of their classes had a class day (not cancelled)
 *   - and the student came to none of them
 * The tutor sees "Inactive" and can switch the student on again. Scanning the
 * card switches the student on by itself.
 */
class InactiveStudents
{
    public const DAYS = 60;

    /** @return array<int, int> tenant id -> students made inactive */
    public function run(?CarbonImmutable $now = null): array
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tz);
        $from = $now->subDays(self::DAYS);
        $done = [];

        $tenants = Tenant::query()->where('auto_inactive', true)->where('status', 'approved')->pluck('id');
        foreach ($tenants as $tenantId) {
            $ids = DB::table('students')
                ->where('students.tenant_id', $tenantId)
                ->where('students.is_active', true)
                ->whereNull('students.deleted_at')
                ->where('students.created_at', '<=', $from->utc())
                // a class of theirs had a class day in these 60 days ...
                ->whereExists(fn ($q) => $q->select(DB::raw(1))
                    ->from('enrollments')
                    ->join('class_sessions', 'class_sessions.class_category_id', '=', 'enrollments.class_category_id')
                    ->whereColumn('enrollments.student_id', 'students.id')
                    ->where('enrollments.is_active', true)
                    ->where('class_sessions.status', '!=', 'cancelled')
                    ->where('class_sessions.date', '>=', $from->toDateString())
                    ->where('class_sessions.date', '<', $now->toDateString()))
                // ... and they came to none
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                    ->from('attendances')
                    ->whereColumn('attendances.student_id', 'students.id')
                    ->where('attendances.marked_at', '>=', $from->utc()))
                ->pluck('students.id');

            if ($ids->isNotEmpty()) {
                foreach ($ids->chunk(500) as $part) {
                    DB::table('students')->whereIn('id', $part)->update([
                        'is_active' => false,
                        'inactive_at' => now(),
                        'inactive_reason' => Student::INACTIVE_NO_ATTENDANCE,
                        'updated_at' => now(),
                    ]);
                }
                $done[$tenantId] = $ids->count();
            }
        }

        return $done;
    }
}
