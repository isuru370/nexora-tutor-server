<?php

namespace App\Services\Reports;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\Student;
use Carbon\CarbonImmutable;

/**
 * One student's month for the profile page: attendance per class (each class
 * day held: came or not) and the receipts paid that month.
 */
class StudentHistory
{
    public function month(Student $student, string $month): array
    {
        $tz = Reports::tz();
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', $tz)->startOfDay();
        $end = $start->endOfMonth();
        $last = min($end->toDateString(), Reports::today()->toDateString());

        $enrollments = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('created_at', '<=', $end->utc())
            ->with(['tutorClass' => fn ($q) => $q->withTrashed()->select('id', 'name'), 'category' => fn ($q) => $q->withTrashed()->select('id', 'name')])
            ->get();

        $came = Attendance::query()->where('student_id', $student->id)
            ->whereHas('session', fn ($q) => $q->whereOnDay('date', '>=', $start->toDateString())->whereOnDay('date', '<=', $end->toDateString()))
            ->get();
        $names = \App\Models\ClassCategory::query()->withTrashed()->whereIn('id', $came->pluck('class_category_id'))
            ->with(['tutorClass' => fn ($q) => $q->withTrashed()->select('id', 'name')])->get()->keyBy('id');

        // Classes: the ones the student is in, and any other class they came to
        $categoryIds = $enrollments->filter(fn (Enrollment $e) => $e->is_active)->pluck('class_category_id')
            ->merge($came->pluck('class_category_id'))->unique()->values();

        $days = ClassSession::query()
            ->whereIn('class_category_id', $categoryIds)
            ->where('status', '!=', ClassSession::CANCELLED)
            ->whereOnDay('date', '>=', $start->toDateString())->whereOnDay('date', '<=', $last)
            ->orderBy('date')->orderBy('start_time')
            ->get()
            ->filter(fn (ClassSession $s) => Reports::ended($s))
            ->groupBy('class_category_id');
        $cameIds = $came->pluck('class_session_id')->flip();

        $classes = $categoryIds->map(function ($categoryId) use ($enrollments, $names, $days, $cameIds, $tz) {
            $enrollment = $enrollments->firstWhere('class_category_id', $categoryId);
            $from = $enrollment?->created_at?->setTimezone($tz)->toDateString();
            // Days since the student joined, plus any day they came
            $list = ($days[$categoryId] ?? collect())
                ->filter(fn (ClassSession $s) => $cameIds->has($s->id) || ! $from || $s->date->toDateString() >= $from)
                ->values();
            $present = $list->filter(fn (ClassSession $s) => $cameIds->has($s->id))->count();
            $other = $names[$categoryId] ?? null;

            return [
                'category_id' => $categoryId,
                'class_name' => $enrollment?->tutorClass?->name ?? $other?->tutorClass?->name,
                'category_name' => $enrollment?->category?->name ?? $other?->name,
                'free_card' => (bool) $enrollment?->free_card,
                'held' => $list->count(),
                'present' => $present,
                'absent' => $list->count() - $present,
                'percent' => $list->isEmpty() ? null : round($present * 100 / $list->count(), 1),
                'days' => $list->map(fn (ClassSession $s) => [
                    'date' => $s->date->toDateString(),
                    'present' => $cameIds->has($s->id),
                ])->all(),
            ];
        })->sortBy('class_name')->values();

        $receipts = Receipt::query()->where('student_id', $student->id)
            ->where('paid_at', '>=', $start->utc())->where('paid_at', '<=', $end->utc())
            ->with('items')
            ->orderByDesc('paid_at')
            ->get();

        return [
            'month' => $month,
            'month_label' => $start->format('F Y'),
            'classes' => $classes->all(),
            'present' => $classes->sum('present'),
            'held' => $classes->sum('held'),
            'payments' => $receipts->map(fn (Receipt $r) => [
                'id' => $r->id,
                'receipt_no' => $r->receipt_no,
                'paid_at' => $r->paid_at?->toIso8601String(),
                'total' => (float) $r->total,
                'payment_method' => $r->payment_method ?? 'cash',
                'cancelled' => $r->isCancelled(),
                'items' => $r->items->map(fn (ReceiptItem $i) => [
                    'description' => $i->description,
                    'amount' => (float) $i->amount,
                ])->all(),
            ])->all(),
            'paid' => (float) $receipts->reject(fn (Receipt $r) => $r->isCancelled())->sum('total'),
        ];
    }
}
