<?php

namespace App\Services\Reports;

use App\Models\Attendance;
use App\Models\ClassCategory;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The phone's simple reports (online):
 *   dayAttendance()   one day: each class held, who came and who did not
 *   classAttendance() one class, a date range: students, most present first
 *   dayCollection()   one day: the receipts and the money
 */
class DailyReports
{
    public function dayAttendance(string $date): array
    {
        $sessions = ClassSession::query()
            ->whereOnDay('date', '=', $date)
            ->where('status', '!=', ClassSession::CANCELLED)
            ->with(['tutorClass' => fn ($q) => $q->withTrashed(), 'category' => fn ($q) => $q->withTrashed()])
            ->orderBy('start_time')
            ->get();

        $came = Attendance::query()->whereIn('class_session_id', $sessions->pluck('id'))
            ->with('student:id,initial_name,card_number')
            ->orderBy('marked_at')
            ->get()
            ->groupBy('class_session_id');

        $endOfDay = CarbonImmutable::parse($date, Reports::tz())->endOfDay()->utc();
        $enrolled = Enrollment::query()
            ->whereIn('class_category_id', $sessions->pluck('class_category_id')->unique())
            ->where('enrollments.is_active', true)
            ->where('created_at', '<=', $endOfDay)
            ->whereHas('student', fn ($q) => $q->where('is_active', true))
            ->with('student:id,initial_name,card_number')
            ->get()
            ->groupBy('class_category_id');

        $classes = $sessions->map(function (ClassSession $s) use ($came, $enrolled) {
            $present = ($came[$s->id] ?? collect())->map(fn (Attendance $a) => self::student($a->student) + [
                'time' => $a->marked_at?->setTimezone(Reports::tz())->format('H:i'),
            ])->values();
            $cameIds = $present->pluck('id')->flip();
            $absent = ($enrolled[$s->class_category_id] ?? collect())
                ->reject(fn (Enrollment $e) => $cameIds->has($e->student_id))
                ->map(fn (Enrollment $e) => self::student($e->student))
                ->sortBy('name')->values();
            $total = $present->count() + $absent->count();

            return [
                'session_id' => $s->id,
                'class_name' => $s->tutorClass?->name,
                'category_name' => $s->category?->name,
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'hall' => $s->hall,
                'total' => $total,
                'present' => $present->count(),
                'absent' => $absent->count(),
                'percent' => $total ? round($present->count() * 100 / $total, 1) : null,
                'present_students' => $present->all(),
                'absent_students' => $absent->all(),
            ];
        })->values();

        return [
            'date' => $date,
            'date_label' => CarbonImmutable::parse($date)->format('l, j F Y'),
            'total' => $classes->sum('total'),
            'present' => $classes->sum('present'),
            'absent' => $classes->sum('absent'),
            'classes' => $classes->all(),
        ];
    }

    public function classAttendance(ClassCategory $category, string $from, string $to): array
    {
        $last = min($to, Reports::today()->toDateString());
        $days = ClassSession::query()
            ->where('class_category_id', $category->id)
            ->where('status', '!=', ClassSession::CANCELLED)
            ->whereOnDay('date', '>=', $from)->whereOnDay('date', '<=', $last)
            ->orderBy('date')
            ->get()
            ->filter(fn (ClassSession $s) => Reports::ended($s))
            ->values();

        $came = Attendance::query()->whereIn('class_session_id', $days->pluck('id'))
            ->get(['student_id', 'class_session_id'])
            ->groupBy('student_id');

        $enrollments = Enrollment::query()
            ->where('class_category_id', $category->id)
            ->where('enrollments.is_active', true)
            ->with('student:id,initial_name,card_number,is_active')
            ->get()
            ->keyBy('student_id');

        // Students in the class, and anyone else who came
        $others = Student::query()->whereIn('id', $came->keys()->diff($enrollments->keys()))
            ->get(['id', 'initial_name', 'card_number'])->keyBy('id');

        $students = $enrollments->map(fn (Enrollment $e) => $e->student)->filter()
            ->merge($others)
            ->map(function (Student $st) use ($days, $came, $enrollments) {
                $joined = $enrollments->get($st->id)?->created_at?->setTimezone(Reports::tz())->toDateString();
                $cameIds = ($came[$st->id] ?? collect())->pluck('class_session_id')->flip();
                // Class days since the student joined (and any day they came)
                $held = $days->filter(fn (ClassSession $s) => $cameIds->has($s->id) || ! $joined || $s->date->toDateString() >= $joined)->count();
                $present = $cameIds->count();

                return self::student($st) + [
                    'held' => $held,
                    'present' => $present,
                    'absent' => max(0, $held - $present),
                    'percent' => $held ? round($present * 100 / $held, 1) : null,
                ];
            })
            ->sort(fn ($a, $b) => [$b['present'], $b['percent'] ?? -1, $a['name']] <=> [$a['present'], $a['percent'] ?? -1, $b['name']])
            ->values();

        $category->loadMissing(['tutorClass' => fn ($q) => $q->withTrashed()]);

        return [
            'class_name' => $category->tutorClass?->name,
            'category_id' => $category->id,
            'category_name' => $category->name,
            'from' => $from,
            'to' => $to,
            'days' => $days->count(),
            'average' => $students->whereNotNull('percent')->avg('percent') !== null
                ? round((float) $students->whereNotNull('percent')->avg('percent'), 1) : null,
            'students' => $students->all(),
        ];
    }

    public function dayCollection(string $date): array
    {
        $tz = Reports::tz();
        $start = CarbonImmutable::parse($date, $tz)->startOfDay();

        $receipts = Receipt::query()
            ->where('paid_at', '>=', $start->utc())->where('paid_at', '<=', $start->endOfDay()->utc())
            ->with('items', 'student:id,initial_name,card_number')
            ->orderBy('paid_at')
            ->get();
        $valid = $receipts->reject(fn (Receipt $r) => $r->isCancelled());
        $items = $valid->flatMap->items;

        return [
            'date' => $date,
            'date_label' => $start->format('l, j F Y'),
            'total' => round((float) $valid->sum('total'), 2),
            'count' => $valid->count(),
            'class_fees' => self::sum($items, ReceiptItem::CLASS_FEE),
            'admissions' => self::sum($items, ReceiptItem::ADMISSION),
            'cards' => self::sum($items, ReceiptItem::CARD_REPLACE),
            'institute' => round((float) $items->sum('institute_amount'), 2),
            'by_method' => $valid->groupBy(fn (Receipt $r) => $r->payment_method ?? 'cash')
                ->map(fn (Collection $list) => round((float) $list->sum('total'), 2))->all(),
            'receipts' => $receipts->sortByDesc('paid_at')->map(fn (Receipt $r) => [
                'id' => $r->id,
                'receipt_no' => $r->receipt_no,
                'time' => $r->paid_at?->setTimezone($tz)->format('H:i'),
                'student' => $r->student ? self::student($r->student) : null,
                'total' => (float) $r->total,
                'payment_method' => $r->payment_method ?? 'cash',
                'cancelled' => $r->isCancelled(),
                'items' => $r->items->map(fn (ReceiptItem $i) => ['description' => $i->description, 'amount' => (float) $i->amount])->all(),
            ])->values()->all(),
        ];
    }

    private static function sum(Collection $items, string $kind): float
    {
        return round((float) $items->where('kind', $kind)->sum('amount'), 2);
    }

    private static function student(?Student $s): array
    {
        return ['id' => $s?->id, 'name' => $s?->initial_name, 'card_number' => $s?->card_number];
    }
}
