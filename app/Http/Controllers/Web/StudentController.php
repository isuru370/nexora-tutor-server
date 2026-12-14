<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentRequest;
use App\Models\Grade;
use App\Models\Student;
use App\Services\Students\StudentQuery;
use App\Services\Students\StudentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Teacher web panel: every student detail (the phone has a short form). */
class StudentController extends Controller
{
    public function __construct(protected StudentService $students)
    {
    }

    public function index(Request $request): View
    {
        return view('students.index', [
            'students' => StudentQuery::search($request->input('search'), $request->input('grade'))->paginate(30)->withQueryString(),
            'grades' => Grade::query()->orderBy('name')->pluck('name'),
            'search' => $request->input('search'),
            'grade' => $request->input('grade'),
        ]);
    }

    public function create(): View
    {
        // Just saved: the popup (admissions -> receipt -> Print / Add to class / Cancel)
        $saved = session('saved_student') ? Student::query()->find(session('saved_student')) : null;

        return view('students.form', [
            'student' => new Student(['gender' => 'male']),
            'grades' => $this->grades(),
            'saved' => $saved,
            'savedAdmissions' => $saved
                ? collect(app(\App\Services\Payments\ReceiptService::class)->admissionsFor($saved))->where('paid', false)->where('is_active', true)->values()
                : collect(),
        ]);
    }

    public function store(StudentRequest $request): RedirectResponse
    {
        $student = $this->students->create($request->validated(), $request->file('photo'));

        // Stay on New student: the admissions popup opens for this student
        return redirect()->route('students.create')->with('saved_student', $student->id);
    }

    public function show(int $student): View
    {
        $model = Student::query()->with('grade')->findOrFail($student);

        return view('students.show', [
            'student' => $model,
            'admissions' => app(\App\Services\Payments\ReceiptService::class)->admissionsFor($model),
            'receipts' => \App\Models\Receipt::query()->where('student_id', $model->id)->latest('id')->limit(20)->get(),
        ]);
    }

    public function edit(int $student): View
    {
        return view('students.form', [
            'student' => Student::query()->with('grade')->findOrFail($student),
            'grades' => $this->grades(),
        ]);
    }

    public function update(StudentRequest $request, int $student): RedirectResponse
    {
        $model = Student::query()->findOrFail($student);
        $this->students->update($model, $request->validated(), $request->file('photo'));

        return redirect()->route('students.show', $model->id)->with('status', 'Student updated.');
    }

    public function photo(int $student): Response
    {
        $photo = Student::query()->findOrFail($student)->photo()->firstOrFail()->makeVisible('data');

        return response(base64_decode($photo->data), 200, [
            'Content-Type' => $photo->mime,
            'Cache-Control' => 'private, max-age=31536000',
        ]);
    }

    private function grades()
    {
        return Grade::query()->orderBy('name')->pluck('name');
    }
}
