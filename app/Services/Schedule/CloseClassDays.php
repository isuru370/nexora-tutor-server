<?php

namespace App\Services\Schedule;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Tenant;
use Carbon\CarbonImmutable;

/**
 * Runs by itself every 15 minutes (php artisan sessions:close).
 *
 * A class day closes 2 hours after it ends (later if the tutor keeps
 * attendance open longer, end of the day with "no time limit"):
 *   at least one attendance -> completed
 *   no attendance           -> cancelled ("No attendance"), no SMS
 * An attendance that comes later (phone synced) makes it completed.
 */
class CloseClassDays
{
    /** @return array{completed: int, cancelled: int} */
    public function run(?CarbonImmutable $now = null): array
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tz);
        $done = ['completed' => 0, 'cancelled' => 0];

        Tenant::query()->each(function (Tenant $tenant) use ($now, $tz, &$done) {
            ClassSession::query()
                ->withoutGlobalScope('tenant')
                ->where('tenant_id', $tenant->id)
                ->where('status', ClassSession::SCHEDULED)
                ->whereOnDay('date', '<=', $now->toDateString())
                ->orderBy('id')
                ->chunkById(200, function ($sessions) use ($tenant, $now, $tz, &$done) {
                    foreach ($sessions as $session) {
                        if ($now->lt($this->closesAt($tenant, $session, $tz))) {
                            continue;
                        }

                        $marked = Attendance::query()->withoutGlobalScope('tenant')
                            ->where('class_session_id', $session->id)->exists();

                        $this->close($session, $marked);
                        $done[$marked ? 'completed' : 'cancelled']++;
                    }
                });
        });

        return $done;
    }

    public function closesAt(Tenant $tenant, ClassSession $session, string $tz): CarbonImmutable
    {
        $end = CarbonImmutable::parse($session->date->toDateString().' '.substr((string) $session->end_time, 0, 5), $tz);
        $at = $end->addHours(ClassSession::CLOSE_AFTER_HOURS);

        // Attendance kept open longer than 2 hours: wait for it
        $open = $tenant->attendance_no_time_limit
            ? $end->endOfDay()
            : $end->addMinutes((int) $tenant->attendance_after_minutes);

        return $open->gt($at) ? $open : $at;
    }

    /** Also used when a late attendance comes for a closed day */
    public function close(ClassSession $session, bool $marked): void
    {
        $session->newQueryWithoutScopes()->whereKey($session->id)->update($marked
            ? ['status' => ClassSession::COMPLETED, 'completed_at' => now(), 'auto_cancelled' => false, 'cancelled_at' => null, 'updated_at' => now()]
            : ['status' => ClassSession::CANCELLED, 'cancelled_at' => now(), 'auto_cancelled' => true, 'note' => $session->note ?: 'No attendance', 'updated_at' => now()]);
    }
}
