<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClassCategory;
use App\Models\ClassSession;
use App\Services\Reports\AdmissionReport;
use App\Services\Reports\DailyReports;
use App\Services\Reports\Reports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/reports/class?category=12&month=2026-12
 *   the class attendance & fees sheet for the phone (same as the web report).
 */
class ReportController extends Controller
{
    public function __construct(private Reports $reports) {}

    public function classMonth(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', 'integer'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $month = $data['month'] ?? now(Reports::tz())->format('Y-m');
        $category = ClassCategory::query()->findOrFail($data['category']);
        $d = $this->reports->classMonth($category->id, $month);

        return response()->json(['data' => [
            'class_name' => $d['class']?->name,
            'category_id' => $category->id,
            'category_name' => $category->name,
            'month' => $month,
            'month_label' => $d['month_label'],
            'monthly' => $d['monthly'],
            'days' => $d['days']->map(fn (ClassSession $s) => [
                'id' => $s->id,
                'date' => $s->date->toDateString(),
                'label' => $s->date->format('j M'),
                'weekday' => $s->date->format('D'),
            ])->values(),
            'per_day' => $d['per_day'],
            'rows' => $d['rows']->map(fn ($r) => [
                'student_id' => $r['student_id'],
                'card' => $r['card'],
                'name' => $r['student_name'],
                'new' => $r['new'],     // joined this month
                'marks' => $r['marks'],
                'came' => $r['came'],
                'absent' => $r['absent'],
                'percent' => $r['percent'],
                'status' => $r['status'],
                'paid' => $r['paid'],
                'paid_on' => $r['paid_on'],
                'alert' => $r['alert'],
            ])->values(),
            'came' => $d['came'],
            'absent' => $d['absent'],
            'percent' => $d['percent'],
            'counts' => (object) $d['counts']->all(),
            'alerts' => $d['alerts'],
            'collected' => $d['collected'],
            'tutor_percent' => $d['tutor_percent'],
            'institute' => $d['institute'],
            'tutor_share' => $d['tutor_share'],
            'months' => collect(AdmissionReport::months())->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]]);
    }

    /** GET /reports/day-attendance?date=2026-12-21: each class of the day, who came and who did not */
    public function dayAttendance(Request $request, DailyReports $reports): JsonResponse
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? Reports::today()->toDateString();

        return response()->json(['data' => $reports->dayAttendance($date)]);
    }

    /** GET /reports/class-attendance?category=12&from=2026-12-01&to=2026-12-31: students, most present first */
    public function classAttendance(Request $request, DailyReports $reports): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $data['from'] ?? Reports::today()->startOfMonth()->toDateString();
        $to = $data['to'] ?? Reports::today()->endOfMonth()->toDateString();
        if (\Carbon\CarbonImmutable::parse($from)->diffInDays(\Carbon\CarbonImmutable::parse($to)) > 400) {
            return response()->json(['message' => 'Choose a range of one year or less.'], 422);
        }

        return response()->json(['data' => $reports->classAttendance(ClassCategory::query()->findOrFail($data['category']), $from, $to)]);
    }

    /** GET /reports/day-collection?date=2026-12-21: the receipts and money of the day */
    public function dayCollection(Request $request, DailyReports $reports): JsonResponse
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? Reports::today()->toDateString();

        return response()->json(['data' => $reports->dayCollection($date)]);
    }

    /**
     * GET /reports/fee-summary?month=2026-12: for the dashboard, each class:
     * the fees to come from its students (expected), paid (collected) and
     * still to come (due). Same numbers as the web Class summary.
     */
    public function feeSummary(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? Reports::today()->format('Y-m');
        $d = $this->reports->classSummary($month);

        return response()->json(['data' => [
            'month' => $month,
            'month_label' => $d['month_label'],
            'expected' => round((float) $d['expected'], 2),
            'collected' => round((float) $d['collected'], 2),
            'due' => round((float) $d['due'], 2),
            'students' => (int) $d['students'],
            'classes' => $d['rows']
                // Classes with students or money this month
                ->filter(fn ($r) => $r['students'] > 0 || $r['collected'] > 0)
                ->map(fn ($r) => [
                    'category_id' => $r['category']->id,
                    'class_id' => $r['category']->tutor_class_id,
                    'name' => $r['name'],
                    'monthly' => (bool) $r['monthly'],
                    'students' => (int) $r['students'],
                    'free' => (int) $r['free'],
                    'paid_students' => (int) $r['paid'],
                    'expected' => round((float) $r['expected'], 2),
                    'collected' => round((float) $r['collected'], 2),
                    'due' => round((float) $r['due'], 2),
                ])->values()->all(),
        ]]);
    }
}
