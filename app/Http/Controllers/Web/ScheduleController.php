<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ClassSession;
use App\Models\TutorClass;
use App\Services\Schedule\ScheduleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Web schedule: one week, edit / cancel / restore / extra day (same rules as the app). */
class ScheduleController extends Controller
{
    public function __construct(private ScheduleService $schedule) {}

    public function index(Request $request): View
    {
        if ($request->input('view') === 'list') {
            return $this->list($request);
        }

        $today = Carbon::parse(ClassSession::today());
        try {
            $week = Carbon::parse($request->string('week')->toString() ?: $today)->startOfWeek(Carbon::MONDAY);
        } catch (\Throwable) {
            $week = $today->copy()->startOfWeek(Carbon::MONDAY);
        }
        $classId = $request->integer('class') ?: null;

        $sessions = $this->schedule
            ->between($week->toDateString(), $week->copy()->addDays(6)->toDateString(), $classId)
            ->groupBy(fn (ClassSession $s) => $s->date->toDateString());

        return view('schedule.index', [
            'week' => $week,
            'today' => $today->toDateString(),
            'days' => collect(range(0, 6))->map(fn ($i) => $week->copy()->addDays($i)),
            'sessions' => $sessions,
            'classes' => TutorClass::query()->with('categories.schedules')->orderBy('name')->get(),
            'classId' => $classId,
        ]);
    }

    /** List view: one month, 20 days a page, with how many came */
    private function list(Request $request): View
    {
        [$month, $classId] = $this->listFilters($request);
        $days = $this->listQuery($month, $classId)->paginate(20)->withQueryString();

        return view('schedule.list', [
            'days' => $days,
            'present' => $this->present($days->getCollection()),
            'month' => $month,
            'months' => $this->monthOptions(),
            'classes' => TutorClass::query()->orderBy('name')->get(['id', 'name']),
            'classId' => $classId,
            'today' => ClassSession::today(),
        ]);
    }

    /** GET /schedule/export?month=&class=&format=xlsx|pdf */
    public function export(Request $request)
    {
        [$month, $classId] = $this->listFilters($request);
        $days = $this->listQuery($month, $classId)->get();
        $present = $this->present($days);
        $time = fn ($t) => Carbon::createFromFormat('H:i', substr((string) $t, 0, 5))->format('g:i A');

        $rows = $days->map(fn (ClassSession $s) => [
            $s->date->format('Y-m-d'),
            $s->date->format('l'),
            $s->tutorClass?->name,
            $s->category?->name,
            $time($s->start_time).' - '.$time($s->end_time),
            $s->hall,
            self::statusText($s),
            $s->is_extra ? 'Extra' : null,
            $s->note,
            (int) ($present[$s->id] ?? 0),
        ])->all();

        $class = $classId ? TutorClass::query()->find($classId)?->name : null;

        return \App\Support\Export::respond(
            $request,
            'Schedule - '.Carbon::createFromFormat('Y-m', $month)->format('F Y').($class ? ' - '.$class : ''),
            ['Date', 'Day', 'Class', 'Category', 'Time', 'Hall', 'Status', 'Extra', 'Note', 'Present'],
            $rows,
            [12, 11, 24, 14, 20, 12, 14, 7, 28, 9],
            wide: true,
        );
    }

    public static function statusText(ClassSession $s): string
    {
        return match (true) {
            $s->status === ClassSession::COMPLETED => 'Completed',
            $s->status === ClassSession::CANCELLED && $s->auto_cancelled => 'No attendance',
            $s->status === ClassSession::CANCELLED => 'Cancelled',
            default => 'Scheduled',
        };
    }

    private function listFilters(Request $request): array
    {
        $month = (string) $request->input('month');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = substr(ClassSession::today(), 0, 7);
        }

        return [$month, $request->integer('class') ?: null];
    }

    private function listQuery(string $month, ?int $classId)
    {
        $from = Carbon::createFromFormat('Y-m-d', $month.'-01');

        return ClassSession::query()
            ->with('tutorClass:id,name', 'category:id,name')
            ->whereBetween('date', [$from->toDateString(), $from->copy()->endOfMonth()->toDateString()])
            ->when($classId, fn ($q) => $q->where('tutor_class_id', $classId))
            ->orderBy('date')->orderBy('start_time');
    }

    private function present($sessions)
    {
        return \App\Models\Attendance::query()
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->selectRaw('class_session_id, count(*) as total')
            ->groupBy('class_session_id')
            ->pluck('total', 'class_session_id');
    }

    private function monthOptions(): array
    {
        $now = Carbon::parse(ClassSession::today())->startOfMonth();
        $out = [];
        for ($i = -12; $i <= 12; $i++) {
            $m = $now->copy()->addMonths($i);
            $out[$m->format('Y-m')] = $m->format('F Y');
        }

        return $out;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validate_($request, 'extra', ['class_category_id' => ['required', 'integer']] + ScheduleService::RULES);
        $session = $this->run('extra', fn () => $this->schedule->addExtra($data));

        return $this->back($session, 'Extra class day added.');
    }

    public function update(Request $request, int $session): RedirectResponse
    {
        $form = 'edit-'.$session;
        $this->run($form, fn () => $this->schedule->editable($session));
        $data = $this->validate_($request, $form, ScheduleService::RULES);

        return $this->back($this->run($form, fn () => $this->schedule->change($session, $data)), 'Class day changed.');
    }

    public function cancel(Request $request, int $session): RedirectResponse
    {
        $form = 'cancel-'.$session;
        $data = $this->validate_($request, $form, ['reason' => ['nullable', 'string', 'max:255']]);

        return $this->back($this->run($form, fn () => $this->schedule->cancel($session, $data['reason'] ?? null)), 'Class day cancelled.');
    }

    public function restore(int $session): RedirectResponse
    {
        return $this->back($this->run('restore', fn () => $this->schedule->restore($session)), 'Class day is back on.');
    }

    /** Every week from a day (from the class page) */
    public function weekly(Request $request, int $schedule): RedirectResponse
    {
        $form = 'weekly-'.$schedule;
        $data = $this->validate_($request, $form, ScheduleService::WEEKLY_RULES);
        $result = $this->run($form, fn () => $this->schedule->changeWeekly($schedule, $data));

        $text = 'Weekly time changed: '.$result['added'].' class '.Str::plural('day', $result['added']).' from '
            .\Carbon\Carbon::parse($data['from'])->format('j M').'.';
        if ($result['kept'] > 0) {
            $text .= ' '.$result['kept'].' marked / cancelled / changed '.Str::plural('day', $result['kept']).' kept as they were.';
        }

        return redirect()->route('classes.show', $result['schedule']->category->tutor_class_id)->with('status', $text);
    }

    /** Errors go back to the open popup ([_form] tells the page which one) */
    private function validate_(Request $request, string $form, array $rules): array
    {
        try {
            return $request->validate($rules, ScheduleService::MESSAGES);
        } catch (ValidationException $e) {
            throw $this->withForm($e, $form);
        }
    }

    private function run(string $form, \Closure $work)
    {
        try {
            return $work();
        } catch (ValidationException $e) {
            throw $this->withForm($e, $form);
        }
    }

    private function withForm(ValidationException $e, string $form): ValidationException
    {
        session()->flash('_form', $form);

        return $e;
    }

    private function back(ClassSession $session, string $status): RedirectResponse
    {
        return redirect()
            ->route('schedule.index', array_filter([
                'week' => $session->date->toDateString(),
                'class' => request()->integer('class') ?: null,
            ]))
            ->with('status', $status);
    }
}
