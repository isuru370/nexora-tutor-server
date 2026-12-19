<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClassCategory;
use App\Models\ClassSession;
use App\Services\Reports\AdmissionReport;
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
}
