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
        $status = in_array($request->input('status'), ['active', 'inactive'], true) ? $request->input('status') : null;

        return view('students.index', [
            'students' => StudentQuery::search($request->input('search'), $request->input('grade'), $status)->paginate(30)->withQueryString(),
            'grades' => Grade::query()->orderBy('name')->pluck('name'),
            'search' => $request->input('search'),
            'grade' => $request->input('grade'),
            'status' => $status,
            'inactiveCount' => Student::query()->where('is_active', false)->count(),
        ]);
    }

    /** GET /students/export?format=xlsx|pdf (same search / grade as the list) */
    public function export(Request $request)
    {
        $students = StudentQuery::search($request->input('search'), $request->input('grade'))->get();
        $ids = $students->pluck('id');
        $tz = config('services.nexora.timezone', 'Asia/Colombo');

        $classes = \App\Models\Enrollment::query()
            ->whereIn('student_id', $ids)->where('enrollments.is_active', true)
            ->with('tutorClass:id,name', 'category:id,name')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($rows) => $rows->map(fn ($e) => $e->tutorClass?->name.' ('.$e->category?->name.($e->free_card ? ', free' : '').')')->join('; '));

        // First valid admission receipt of each student
        $admission = \App\Models\ReceiptItem::query()
            ->join('receipts', 'receipts.id', '=', 'receipt_items.receipt_id')
            ->join('admissions', 'admissions.id', '=', 'receipt_items.admission_id')
            ->whereNull('receipts.cancelled_at')
            ->whereIn('receipt_items.student_id', $ids)
            ->where('receipt_items.kind', \App\Models\ReceiptItem::ADMISSION)
            ->where('admissions.type', \App\Models\Admission::NEW_STUDENT)
            ->orderBy('receipts.id')
            ->get(['receipt_items.student_id', 'receipts.receipt_no'])
            ->unique('student_id')
            ->pluck('receipt_no', 'student_id');

        $phone = fn ($m) => $m ? \App\Support\Phone::display($m) : null;
        $rows = $students->map(fn (Student $s) => [
            $s->card_number,
            $s->initial_name,
            $s->full_name,
            $s->gender === 'female' ? 'Female' : 'Male',
            $s->grade?->name,
            $s->school,
            $s->birthday?->format('Y-m-d'),
            $phone($s->guardian_mobile),
            $phone($s->whatsapp_mobile),
            $s->address,
            $classes->get($s->id),
            $admission->has($s->id) ? 'Paid · '.$admission[$s->id] : 'Not paid',
            $s->created_at?->setTimezone($tz)->format('Y-m-d'),
        ])->all();

        $filters = collect([
            $request->input('grade') ? 'Grade '.$request->input('grade') : null,
            $request->input('search') ? '"'.$request->input('search').'"' : null,
        ])->filter()->join(', ');

        return \App\Support\Export::respond(
            $request,
            'Students'.($filters ? ' - '.$filters : ''),
            ['Card', 'Name', 'Full name', 'Gender', 'Grade', 'School', 'Birthday', 'Parent mobile', 'WhatsApp', 'Address', 'Classes', 'Admission', 'Joined'],
            $rows,
            [10, 22, 30, 8, 7, 24, 12, 15, 15, 30, 40, 18, 12],
            wide: true,
        );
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

    /** POST /students/{id}/active: switch on / off (never deleted) */
    public function active(Request $request, int $student): RedirectResponse
    {
        $model = Student::query()->findOrFail($student);
        $request->boolean('active') ? $model->activate() : $model->deactivate();

        return back()->with('status', $model->initial_name.($model->is_active ? ' is active again.' : ' is now inactive.'));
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
