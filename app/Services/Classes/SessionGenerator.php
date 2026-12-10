<?php

namespace App\Services\Classes;

use App\Models\ClassCategory;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;

/**
 * Makes one class day for every week of a category:
 * every <day_of_week> from the first day of start_month to the last day of end_month.
 *
 *   Theory, Saturday, 2027-01 .. 2027-03  ->  2 Jan, 9 Jan ... 27 Mar  (13 days)
 */
class SessionGenerator
{
    /** @return int how many class days were made */
    public function generate(ClassCategory $category): int
    {
        $dates = $this->dates(
            CarbonImmutable::parse($category->start_month)->startOfMonth(),
            CarbonImmutable::parse($category->end_month)->endOfMonth(),
            (int) $category->day_of_week,
        );

        $now = now();
        $rows = array_map(fn (string $date) => [
            'tenant_id' => $category->tenant_id,
            'tutor_class_id' => $category->tutor_class_id,
            'class_category_id' => $category->id,
            'date' => $date,
            'start_time' => $category->start_time,
            'end_time' => $category->end_time,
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
