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
