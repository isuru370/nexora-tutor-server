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

    public function index(): View
    {
        return view('classes.index', ['classes' => ClassQuery::list()->get()]);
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
