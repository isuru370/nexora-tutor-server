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

    /** GET /students/find?q=  quick search for popups (name, card, parent mobile or a scanned QR) */
    public function find(Request $request): \Illuminate\Http\JsonResponse
    {
        $q = trim((string) $request->input('q'));
        if (str_starts_with($q, '{')) {
            $q = (string) \App\Support\CardNumber::normalize($q);
        }
        if (mb_strlen($q) < 2 && ! $request->boolean('exact')) {
            return response()->json(['data' => []]);
        }

        // ?exact=1: only this card number (replace card)
        $students = $request->boolean('exact')
            ? Student::query()->with('grade')->where('card_number', \App\Support\CardNumber::normalize($q))->limit(1)->get()
            : StudentQuery::search($q)->where('is_active', true)->limit(8)->get();
        $joined = \App\Models\Enrollment::query()
            ->whereIn('student_id', $students->pluck('id'))
            ->get(['student_id', 'class_category_id'])
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->pluck('class_category_id')->values());

        return response()->json(['data' => $students->map(fn (Student $s) => [
            'id' => $s->id,
            'name' => $s->initial_name,
            'card' => $s->card_number,
            'grade' => $s->grade?->name,
            'grade_id' => $s->grade_id,
            'photo' => $s->hasPhoto() ? route('students.photo', $s->id).'?v='.$s->photo_updated_at->timestamp : null,
            'letter' => strtoupper(mb_substr(preg_replace('/^([A-Za-z]\.\s*)+/', '', $s->initial_name) ?: $s->initial_name, 0, 1)),
            'joined' => $joined->get($s->id, collect())->all(),
        ])->values()]);
    }

    public function show(int $student): View
    {
        $model = Student::query()->with('grade')->findOrFail($student);

        return view('students.show', [
            'student' => $model,
            'admissions' => app(\App\Services\Payments\ReceiptService::class)->admissionsFor($model),
            'receipts' => \App\Models\Receipt::query()->with('items')->where('student_id', $model->id)->latest('id')->limit(20)->get(),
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
