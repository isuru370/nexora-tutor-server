<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClassRequest;
use App\Models\CategoryType;
use App\Models\TutorClass;
use App\Services\Classes\ClassQuery;
use App\Services\Classes\ClassService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Teacher web panel: same StoreClassRequest + ClassService as the app. */
class ClassController extends Controller
{
    public function __construct(protected ClassService $classes)
    {
    }

    /** GET /classes?search=&grade=&subject=&day=  20 a page */
    public function index(Request $request): View
    {
        $f = [
            'search' => trim((string) $request->input('search')),
            'grade' => $request->integer('grade') ?: null,
            'subject' => $request->integer('subject') ?: null,
            'day' => in_array($request->integer('day'), range(1, 7), true) ? $request->integer('day') : null,
        ];

        $classes = ClassQuery::list()
            ->when($f['search'] !== '', fn ($q) => $q->where('name', 'like', '%'.$f['search'].'%'))
            ->when($f['grade'], fn ($q) => $q->where('grade_id', $f['grade']))
            ->when($f['subject'], fn ($q) => $q->where('subject_id', $f['subject']))
            ->when($f['day'], fn ($q) => $q->whereHas('categories.schedules', fn ($s) => $s->where('day_of_week', $f['day'])))
            ->paginate(20)
            ->withQueryString();

        // Students in each class (one query for the page)
        $students = \App\Models\Enrollment::query()
            ->where('enrollments.is_active', true)
            ->whereIn('tutor_class_id', $classes->pluck('id'))
            ->selectRaw('tutor_class_id, count(distinct student_id) as total')
            ->groupBy('tutor_class_id')
            ->pluck('total', 'tutor_class_id');

        return view('classes.index', [
            'classes' => $classes,
            'students' => $students,
            'f' => $f,
            'grades' => \App\Models\Grade::query()->orderBy('name')->get(['id', 'name']),
            'subjects' => \App\Models\Subject::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** GET /classes/export?format=xlsx|pdf  one row per category */
    public function export(Request $request)
    {
        $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $time = fn ($t) => \Carbon\Carbon::createFromFormat('H:i', substr((string) $t, 0, 5))->format('g:i A');
        $classes = ClassQuery::list()->orderBy('name')->get();

        $students = \App\Models\Enrollment::query()
            ->where('enrollments.is_active', true)
            ->selectRaw('class_category_id, count(*) as total, sum(case when free_card then 1 else 0 end) as free')
            ->groupBy('class_category_id')
            ->get()
            ->keyBy('class_category_id');

        $rows = [];
        foreach ($classes as $class) {
            foreach ($class->categories as $cat) {
                $first = $cat->schedules->sortBy('id')->first();
                $rows[] = [
                    $class->name,
                    $class->grade?->name,
                    $class->subject?->name,
                    $cat->name,
                    $cat->fee_type === 'monthly' ? 'Monthly' : 'Per class',
                    $first ? $first->start_month->format('M Y').' - '.$first->end_month->format('M Y') : null,
                    $cat->schedules->sortBy('id')->map(fn ($s) => $days[$s->day_of_week].' '.$time($s->start_time).'-'.$time($s->end_time).($s->hall ? ' ('.$s->hall.')' : ''))->join('; '),
                    $cat->feeOptions->map(fn ($f) => $f->name.' Rs. '.number_format((float) $f->amount, 2))->join('; '),
                    (int) ($students[$cat->id]->total ?? 0),
                    (int) ($students[$cat->id]->free ?? 0),
                ];
            }
        }

        return \App\Support\Export::respond(
            $request,
            'Classes',
            ['Class', 'Grade', 'Subject', 'Category', 'Fee type', 'Months', 'Days & times', 'Fees', 'Students', 'Free cards'],
            $rows,
            [24, 7, 14, 14, 10, 20, 40, 36, 9, 9],
            wide: true,
        );
    }

    public function create(Request $request): View
    {
        return view('classes.create', [
            'subject' => $request->user()->tenant->subject,
            // The teacher's own category names (Theory, Revision, Group class ...)
            'categoryTypes' => CategoryType::forCurrentTenant()->pluck('name')->all(),
        ]);
    }

    public function store(StoreClassRequest $request): RedirectResponse
    {
        $class = $this->classes->create($request->validated());

        return redirect()
            ->route('classes.show', $class->id)
            ->with('status', 'Class saved. All class days are ready.');
    }

    public function show(int $class): View
    {
        $class = ClassQuery::detail()->findOrFail($class);

        $upcoming = $class->sessions()
            ->with('category')
            ->where('date', '>=', today()->toDateString())
            ->orderBy('date')
            ->orderBy('start_time')
            ->limit(8)
            ->get();

        // Students of each category
        $students = \App\Models\Enrollment::query()
            ->where('tutor_class_id', $class->id)
            ->where('enrollments.is_active', true)
            ->with('student.grade', 'feeOption')
            ->get()
            ->filter(fn ($e) => $e->student)
            ->sortBy(fn ($e) => $e->student->initial_name)
            ->groupBy('class_category_id');

        return view('classes.show', ['class' => $class, 'upcoming' => $upcoming, 'students' => $students]);
    }

    public function destroy(int $class): RedirectResponse
    {
        $this->classes->archive(TutorClass::query()->findOrFail($class));

        return redirect()->route('classes.index')->with('status', 'Class removed.');
    }
}
