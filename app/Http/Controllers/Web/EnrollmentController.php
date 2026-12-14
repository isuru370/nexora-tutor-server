<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\TutorClass;
use App\Services\Enrollments\EnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Web: add a student to a class (class -> category -> fee option / free card). */
class EnrollmentController extends Controller
{
    public function __construct(private EnrollmentService $enrollments) {}

    public function create(int $student): View
    {
        $model = Student::query()->with('grade')->findOrFail($student);
        $current = $this->enrollments->forStudent($model);
        $days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

        $classes = TutorClass::query()
            ->with(['grade', 'categories.schedules', 'categories.feeOptions'])
            ->orderBy('name')
            ->get();

        // For the form (Alpine)
        $options = $classes->map(fn (TutorClass $c) => [
            'id' => $c->id,
            'name' => $c->name,
            'grade_id' => $c->grade_id,
            'categories' => $c->categories->map(fn ($cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'fee_type' => $cat->fee_type,
                'days' => $cat->schedules->sortBy('id')->map(fn ($s) => $days[$s->day_of_week].' '.substr($s->start_time, 0, 5))->join(', '),
                'joined' => $current->contains('class_category_id', $cat->id),
                'fees' => $cat->feeOptions->map(fn ($f) => [
                    'id' => $f->id, 'name' => $f->name, 'amount' => (float) $f->amount, 'default' => (bool) $f->is_default,
                ])->values(),
            ])->values(),
        ])->values();

        // Only one class of the student's grade: chosen already
        $sameGrade = $model->grade_id ? $classes->where('grade_id', $model->grade_id) : collect();

        return view('enrollments.create', [
            'student' => $model,
            'current' => $current,
            'options' => $options,
            'preselect' => $sameGrade->count() === 1 ? $sameGrade->first()->id : null,
        ]);
    }

    public function store(Request $request, int $student): RedirectResponse
    {
        $model = Student::query()->findOrFail($student);
        $data = $request->validate([
            'class_category_id' => ['required', 'integer'],
            'fee_option_id' => ['nullable', 'integer'],
            'free_card' => ['nullable', 'boolean'],
        ], ['class_category_id.required' => 'Choose a class and a category.']);

        $enrollment = $this->enrollments->enroll(
            $model,
            (int) $data['class_category_id'],
            isset($data['fee_option_id']) ? (int) $data['fee_option_id'] : null,
            $request->boolean('free_card'),
            (string) Str::uuid(),
            $request->user(),
        );
        $enrollment->load('tutorClass', 'category');

        // Added from the class page: back there
        if ($request->input('back') === 'class') {
            return redirect()
                ->route('classes.show', $enrollment->tutor_class_id)
                ->with('status', $model->initial_name.' added to '.$enrollment->category?->name.'.');
        }

        return redirect()
            ->route('enrollments.create', $model->id)
            ->with('status', $model->initial_name.' added to '.$enrollment->tutorClass?->name.' · '.$enrollment->category?->name.'.');
    }
}
