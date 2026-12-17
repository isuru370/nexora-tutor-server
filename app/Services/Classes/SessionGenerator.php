<?php

namespace App\Services\Classes;

use App\Models\ClassSchedule;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;

/**
 * Makes one class day for every week of a schedule:
 * every <day_of_week> from the first day of start_month to the last day of end_month.
 *
 *   Saturday, 2027-01 .. 2027-03  ->  2 Jan, 9 Jan ... 27 Mar  (13 days)
 */
class SessionGenerator
{
    /** @return int how many class days were made */
    public function generate(ClassSchedule $schedule, int $tutorClassId, ?CarbonImmutable $from = null): int
    {
        $start = CarbonImmutable::parse($schedule->start_month)->startOfMonth();
        if ($from && $from->gt($start)) {
            $start = $from->startOfDay();
        }

        $dates = $this->dates(
            $start,
            CarbonImmutable::parse($schedule->end_month)->endOfMonth(),
            (int) $schedule->day_of_week,
        );

        $now = now();
        $rows = array_map(fn (string $date) => [
            'tenant_id' => $schedule->tenant_id,
            'tutor_class_id' => $tutorClassId,
            'class_category_id' => $schedule->class_category_id,
            'class_schedule_id' => $schedule->id,
            'date' => $date,
            'start_time' => $schedule->start_time,
            'end_time' => $schedule->end_time,
            'hall' => $schedule->hall,
            'status' => ClassSession::SCHEDULED,
            'created_at' => $now,
            'updated_at' => $now,
        ], $dates);

        foreach (array_chunk($rows, 200) as $chunk) {
            ClassSession::query()->insertOrIgnore($chunk);
        }

        return count($rows);
    }

    /**
     * @param  int  $dayOfWeek  1 = Monday ... 7 = Sunday
     * @return array<int, string> Y-m-d
     */
    public function dates(CarbonImmutable $from, CarbonImmutable $to, int $dayOfWeek): array
    {
        $date = $from->startOfDay();

        while ($date->dayOfWeekIso !== $dayOfWeek) {
            $date = $date->addDay();
        }

        $dates = [];
        while ($date->lte($to)) {
            $dates[] = $date->toDateString();
            $date = $date->addWeek();
        }

        return $dates;
    }
}
