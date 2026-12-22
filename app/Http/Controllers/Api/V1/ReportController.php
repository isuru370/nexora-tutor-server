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

    /**
     * GET /reports/monthly-profit?month=2026-12: the app's Monthly profit page.
     *   classes: the month's fees per class (to come, collected, %, institute
     *            share and the tutor's share)
     *   money:   money taken in the month (class fees, admissions, cards),
     *            institute share, the tutor's income, expenses, profit
     *   expenses: the month's expenses, and how much more can be added
     */
    public function monthlyProfit(Request $request): JsonResponse
    {
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? Reports::today()->format('Y-m');
        $summary = $this->reports->classSummary($month);
        $income = $this->reports->monthlyIncome($month);
        $t = $income['totals'];
        $from = \Carbon\CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', Reports::tz());
        $expenses = \App\Models\Expense::query()
            ->whereOnDay('date', '>=', $from->toDateString())->whereOnDay('date', '<=', $from->endOfMonth()->toDateString())
            ->orderByDesc('date')->orderByDesc('id')->get();
        $r = fn ($v) => round((float) $v, 2);

        return response()->json(['data' => [
            'month' => $month,
            'month_label' => $income['month_label'],
            'classes' => $summary['rows']
                ->filter(fn ($row) => $row['students'] > 0 || $row['collected'] > 0)
                ->map(fn ($row) => [
                    'category_id' => $row['category']->id,
                    'name' => $row['name'],
                    'students' => (int) $row['students'],
                    'free' => (int) $row['free'],
                    'expected' => $r($row['expected']),
                    'collected' => $r($row['collected']),
                    'percent' => $row['expected'] > 0 ? round(min(100, $row['collected'] * 100 / $row['expected']), 1) : null,
                    'tutor_percent' => (float) $row['tutor_percent'],
                    'institute' => $r($row['institute']),
                    'tutor' => $r($row['collected'] - $row['institute']),
                ])->values()->all(),
            'fees' => [
                'expected' => $r($summary['expected']),
                'collected' => $r($summary['collected']),
                'percent' => $summary['expected'] > 0 ? round(min(100, $summary['collected'] * 100 / $summary['expected']), 1) : null,
            ],
            'money' => [
                'class_fees' => $r($t['class_fee'] ?? 0),
                'admissions' => $r($t['admission'] ?? 0),
                'cards' => $r($t['card_replace'] ?? 0),
                'total' => $r($t['total']),
                'institute' => $r($t['institute']),
                'income' => $r($t['tutor']),
                'expenses' => $r($t['expenses']),
                'profit' => $r($t['net']),
            ],
            'expenses' => $expenses->map->toApi()->values(),
            'expense_categories' => \App\Models\Expense::categoryNames(),
            // Expenses cannot be more than the tutor's income of the month
            'can_add' => $r(max(0, $t['tutor'] - $t['expenses'])),
        ]]);
    }
}
