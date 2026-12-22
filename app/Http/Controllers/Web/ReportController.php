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
        'summary' => 'Class summary',
        'daily-attendance' => 'Daily attendance',
        'income' => 'Monthly income',
        'daily-income' => 'Daily income',
        'dues' => 'Fee dues',
        'students' => 'Students by class',
    ];

    /** Reports menu: group => [tab / route => label] (admission + card pages are their own controllers) */
    public static function menu(): array
    {
        return [
            'Attendance' => [
                ['reports.show', 'class', 'Class attendance & fees'],
                ['reports.show', 'summary', 'Class summary'],
                ['reports.show', 'daily-attendance', 'Daily attendance'],
            ],
            'Money' => [
                ['reports.show', 'income', 'Monthly income'],
                ['reports.show', 'daily-income', 'Daily income'],
                ['reports.show', 'dues', 'Fee dues'],
                ['unpaid.index', null, 'Admissions'],
                ['cards.report', null, 'Card replace'],
            ],
            'Students' => [
                ['reports.show', 'students', 'Students by class'],
            ],
        ];
    }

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
            'summary' => $this->reports->classSummary($f['month']),
            'dues' => $this->reports->feeDues($f['class']),
            'students' => $this->reports->studentsByClass($f['class']),
        };

        // One class (the Class dropdown), then search (screen, PDF and Excel alike)
        if ($tab === 'summary' && $f['class']) {
            $data = $this->onlyClass($data, $f['class']);
        }
        $data = $this->search($tab, $data, $f['q']);
        $title = $this->title($tab, $f, $data);

        if ($request->input('format') === 'xlsx' && $data !== null) {
            return $this->excel($request, $tab, $title, $data);
        }

        // Long lists: pages on screen (PDF / Excel have every row)
        $page = null;
        if ($request->input('format') !== 'pdf' && isset(self::PER_PAGE[$tab]) && $data !== null) {
            $list = $tab === 'students' ? $data : $data['rows'];
            $page = new \Illuminate\Pagination\LengthAwarePaginator(
                $list->forPage(\Illuminate\Pagination\Paginator::resolveCurrentPage(), self::PER_PAGE[$tab])->values(),
                $list->count(),
                self::PER_PAGE[$tab],
                null,
                ['path' => $request->url(), 'query' => $request->except('page')],
            );
        }

        $view = [
            'tab' => $tab, 'tabs' => self::TABS, 'f' => $f, 'data' => $data, 'title' => $title, 'page' => $page,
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
            'q' => mb_strtolower(trim((string) $request->input('q'))),
        ];
    }

    /** Rows on one screen page */
    private const PER_PAGE = ['dues' => 50, 'summary' => 30, 'students' => 8, 'daily-attendance' => 60];

    /** Tabs with a search box: student name / card, or class name */
    public const SEARCH = [
        'dues' => 'Student name or card',
        'students' => 'Student name or card',
    ];

    /** Class summary of one class: its categories, and the totals of those */
    private function onlyClass(array $data, int $classId): array
    {
        $data['rows'] = $data['rows']->filter(fn ($r) => $r['category']->tutor_class_id === $classId)->values();
        foreach (['students', 'expected', 'collected', 'due'] as $k) {
            $data[$k] = $data['rows']->sum($k);
        }
        $data['percent'] = $data['rows']->where('days', '>', 0)->avg('percent') ?? 0.0;

        return $data;
    }

    private function search(string $tab, mixed $data, string $q): mixed
    {
        if ($q === '' || $data === null || ! isset(self::SEARCH[$tab])) {
            return $data;
        }
        $has = fn (?string $text) => str_contains(mb_strtolower((string) $text), $q);
        $student = fn ($s) => $s && ($has($s->initial_name) || $has($s->card_number));

        if ($tab === 'students') {
            return $data->map(fn ($g) => ['name' => $g['name'], 'students' => $g['students']->filter(fn ($e) => $student($e->student))->values()])
                ->filter(fn ($g) => $g['students']->isNotEmpty())->values();
        }

        $rows = match ($tab) {
            'dues' => $data['rows']->filter(fn ($r) => $student($r['student'])),
            'summary' => $data['rows']->filter(fn ($r) => $has($r['name'])),
            'daily-attendance' => $data['rows']->filter(fn ($r) => $has($r['session']->tutorClass?->name.' '.$r['session']->category?->name)),
        };
        $data['rows'] = $rows->values();

        // Totals of what is shown
        if ($tab === 'dues') {
            $data['students'] = $data['rows']->pluck('student.id')->unique()->count();
            $data['total'] = (float) $data['rows']->sum('amount');
        }
        if ($tab === 'summary') {
            foreach (['students', 'expected', 'collected', 'due'] as $k) {
                $data[$k] = $data['rows']->sum($k);
            }
            $data['percent'] = $data['rows']->where('days', '>', 0)->avg('percent') ?? 0.0;
        }

        return $data;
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
            'summary' => 'Class summary - '.$month.$this->className($f['class']),
            'dues' => 'Fee dues - '.now(Reports::tz())->format('j M Y').$this->className($f['class']),
            'students' => 'Students by class'.$this->className($f['class']),
        };
    }

    private function className(?int $id): string
    {
        return $id ? ' - '.(TutorClass::query()->find($id)?->name ?? '') : '';
    }

    private function excel(Request $request, string $tab, string $title, $data)
    {
        $phone = fn ($m) => $m ? \App\Support\Phone::display($m) : null;

        if ($tab === 'summary') {
            $rows = $data['rows']->map(fn ($r) => [
                $r['name'], $r['monthly'] ? 'Monthly' : 'Per class', $r['students'], $r['free'], $r['days'], $r['percent'].'%',
                $r['paid'], (float) $r['expected'], (float) $r['collected'], (float) $r['due'],
            ])->all();
            $rows[] = ['Total', null, $data['students'], null, null, null, null, $data['expected'], $data['collected'], $data['due']];

            return Export::respond($request, $title, ['Class', 'Fee type', 'Students', 'Free cards', 'Class days', 'Attendance', 'Paid', 'Expected (Rs.)', 'Collected (Rs.)', 'Due (Rs.)'], $rows, [32, 10, 9, 9, 9, 10, 7, 14, 14, 12], wide: true);
        }

        if ($tab === 'dues') {
            $rows = $data['rows']->map(fn ($r) => [
                $r['student']->card_number, $r['student']->initial_name, $phone($r['student']->guardian_mobile), $r['class'],
                implode(', ', $r['items']), $r['count'], (float) $r['amount'],
            ])->all();

            return Export::respond($request, $title, ['Card', 'Student', 'Parent mobile', 'Class', 'Not paid', 'Count', 'Amount (Rs.)'], $rows, [10, 24, 15, 30, 40, 7, 14], (float) $data['total'], wide: true);
        }

        if ($tab === 'students') {
            $rows = [];
            foreach ($data as $group) {
                foreach ($group['students'] as $i => $e) {
                    $rows[] = [$group['name'], $i + 1, $e->student->card_number, $e->student->initial_name, $e->student->grade?->name,
                        $phone($e->student->guardian_mobile), $phone($e->student->whatsapp_mobile),
                        $e->free_card ? 'Free card' : ($e->feeOption?->name.' Rs. '.number_format((float) $e->feeOption?->amount, 2)),
                        $e->created_at?->setTimezone(Reports::tz())->format('Y-m-d')];
                }
            }

            return Export::respond($request, $title, ['Class', '#', 'Card', 'Student', 'Grade', 'Parent mobile', 'WhatsApp', 'Fee', 'Joined'], $rows, [30, 5, 10, 24, 7, 15, 15, 22, 12], wide: true);
        }

        $rs = fn ($v) => (float) $v;

        if ($tab === 'class') {
            $status = ['paid' => 'Paid', 'part' => 'Partly paid', 'unpaid' => 'Unpaid', 'free' => 'Free card', 'no_attendance' => 'No attendance', 'no_fee' => 'No fee set'];
            $header = ['#', 'Card', 'Student', ...$data['days']->map(fn ($d) => $d->date->format('d D'))->all(), 'Present', 'Absent', '%', 'Fee', 'Paid on', 'Paid (Rs.)'];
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

            return Export::respond($request, $title, ['Date', 'Class', 'Category', 'Time', 'Status', 'In class', 'Present', 'Absent', '%'], $rows, [16, 24, 14, 14, 10, 9, 8, 8, 8], wide: true);
        }

        // Income (daily rows)
        $rows = $data['rows']->map(fn ($r) => [
            $r['date']->format('Y-m-d D'), $r['receipts'], $rs($r['admission']), $rs($r['class_fee']), $rs($r['card_replace']), $rs($r['total']), $rs($r['institute']), $rs($r['expenses']), $rs($r['net']),
        ])->all();
        $t = $data['totals'];
        $rows[] = ['Total', $t['receipts'], $rs($t['admission']), $rs($t['class_fee']), $rs($t['card_replace']), $rs($t['total']), $rs($t['institute']), $rs($t['expenses']), $rs($t['net'])];

        return Export::respond($request, $title, ['Date', 'Receipts', 'Admission (Rs.)', 'Class fees (Rs.)', 'Card replace (Rs.)', 'Income (Rs.)', 'Institute share (Rs.)', 'Expenses (Rs.)', 'Profit (Rs.)'], $rows, [16, 10, 15, 15, 15, 15, 16, 15, 15], wide: true);
    }
}
