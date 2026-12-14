<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ClassCategory;
use App\Models\TutorClass;
use App\Services\Reports\AdmissionReport;
use App\Services\Reports\Reports;
use App\Support\Export;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Reports page (tabs):
 *   class             monthly class attendance + fee (like the old Nexora sheet)
 *   income            monthly income
 *   daily-attendance  date range
 *   daily-income      date range
 * ?format=xlsx (Excel) or pdf (print page -> Save as PDF), otherwise the page.
 */
class ReportController extends Controller
{
    public const TABS = [
        'class' => 'Class attendance & fees',
        'income' => 'Monthly income',
        'daily-attendance' => 'Daily attendance',
        'daily-income' => 'Daily income',
    ];

    public function __construct(private Reports $reports) {}

    public function show(Request $request, string $tab = 'class')
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);

        $f = $this->filters($request);
        $data = match ($tab) {
            'class' => $f['category'] ? $this->reports->classMonth($f['category'], $f['month']) : null,
            'income' => $this->reports->monthlyIncome($f['month']),
            'daily-attendance' => $this->reports->dailyAttendance($f['from'], $f['to'], $f['class']),
            'daily-income' => $this->reports->dailyIncome($f['from'], $f['to']),
        };

        $title = $this->title($tab, $f, $data);

        if ($request->input('format') === 'xlsx' && $data) {
            return $this->excel($request, $tab, $title, $data);
        }

        $view = [
            'tab' => $tab, 'tabs' => self::TABS, 'f' => $f, 'data' => $data, 'title' => $title,
            'months' => AdmissionReport::months(),
            'categories' => ClassCategory::query()->with('tutorClass:id,name')->get()
                ->sortBy(fn ($c) => ($c->tutorClass->name ?? '').' '.$c->name)->values(),
            'classes' => TutorClass::query()->orderBy('name')->get(['id', 'name']),
            'tenant' => $request->user()->tenant,
        ];

        return view($request->input('format') === 'pdf' ? 'reports.print' : 'reports.index', $view);
    }

    private function filters(Request $request): array
    {
        $tz = Reports::tz();
        $month = (string) $request->input('month');
        if (! AdmissionReport::range($month)) {
            $month = now($tz)->format('Y-m');
        }

        $parse = function ($v, CarbonImmutable $fallback) use ($tz) {
            try {
                return $v ? CarbonImmutable::createFromFormat('Y-m-d', (string) $v, $tz)->startOfDay() : $fallback;
            } catch (\Throwable) {
                return $fallback;
            }
        };
        $today = Reports::today();
        $from = $parse($request->input('from'), $today->startOfMonth());
        $to = $parse($request->input('to'), $today);
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) > 92) {
            $to = $from->addDays(92);       // at most about 3 months at a time
        }

        $category = $request->integer('category') ?: null;
        if (! $category) {
            $category = ClassCategory::query()->orderBy('id')->value('id');
        }

        return [
            'month' => $month, 'from' => $from, 'to' => $to,
            'category' => $category, 'class' => $request->integer('class') ?: null,
        ];
    }

    private function title(string $tab, array $f, $data): string
    {
        $range = $f['from']->format('j M Y').' - '.$f['to']->format('j M Y');
        $month = CarbonImmutable::createFromFormat('Y-m-d', $f['month'].'-01')->format('F Y');

        return match ($tab) {
            'class' => 'Monthly class attendance - '.$month.($data ? ' - '.$data['class']?->name.' '.$data['category']->name : ''),
            'income' => 'Monthly income - '.$month,
            'daily-attendance' => 'Daily attendance - '.$range,
            'daily-income' => 'Daily income - '.$range,
        };
    }

    private function excel(Request $request, string $tab, string $title, array $data)
    {
        $rs = fn ($v) => (float) $v;

        if ($tab === 'class') {
            $status = ['paid' => 'Paid', 'part' => 'Partly paid', 'unpaid' => 'Unpaid', 'free' => 'Free card', 'no_attendance' => 'No attendance', 'no_fee' => 'No fee set'];
            $header = ['#', 'Card', 'Student', ...$data['days']->map(fn ($d) => $d->date->format('d D'))->all(), 'Came', 'Absent', '%', 'Fee', 'Paid on', 'Paid (Rs.)'];
            $rows = $data['rows']->values()->map(fn ($r, $i) => [
                $i + 1, $r['card'], $r['name'],
                ...array_map(fn ($m) => $m === null ? '-' : ($m ? '✔' : '✘'), $r['marks']),
                $r['came'], $r['absent'], $r['percent'].'%', $status[$r['status']] ?? $r['status'], $r['paid_on'], $rs($r['paid']),
            ])->all();

            return Export::respond($request, $title, $header, $rows, [5, 12, 28, ...array_fill(0, $data['days']->count(), 7), 7, 7, 8, 14, 10, 12], (float) $data['collected'], wide: true);
        }

        if ($tab === 'daily-attendance') {
            $rows = $data['rows']->map(fn ($r) => [
                $r['session']->date->format('Y-m-d D'), $r['session']->tutorClass?->name, $r['session']->category?->name,
                substr($r['session']->start_time, 0, 5).' - '.substr($r['session']->end_time, 0, 5),
                $r['cancelled'] ? 'Cancelled' : 'Held', $r['in_class'], $r['came'], $r['absent'],
                $r['percent'] === null ? null : $r['percent'].'%',
            ])->all();
            $rows[] = ['Total', null, null, null, $data['held'].' held', null, $data['came'], $data['absent'], $data['percent'].'%'];

            return Export::respond($request, $title, ['Date', 'Class', 'Category', 'Time', 'Status', 'In class', 'Came', 'Absent', '%'], $rows, [16, 24, 14, 14, 10, 9, 8, 8, 8], wide: true);
        }

        // Income (daily rows)
        $rows = $data['rows']->map(fn ($r) => [
            $r['date']->format('Y-m-d D'), $r['receipts'], $rs($r['admission']), $rs($r['class_fee']), $rs($r['card_replace']), $rs($r['total']), $rs($r['expenses']), $rs($r['net']),
        ])->all();
        $t = $data['totals'];
        $rows[] = ['Total', $t['receipts'], $rs($t['admission']), $rs($t['class_fee']), $rs($t['card_replace']), $rs($t['total']), $rs($t['expenses']), $rs($t['net'])];

        return Export::respond($request, $title, ['Date', 'Receipts', 'Admission (Rs.)', 'Class fees (Rs.)', 'Card replace (Rs.)', 'Income (Rs.)', 'Expenses (Rs.)', 'Profit (Rs.)'], $rows, [16, 10, 16, 16, 18, 16, 16, 16], wide: true);
    }
}
