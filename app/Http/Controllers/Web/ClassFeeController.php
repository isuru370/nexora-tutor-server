<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Api\V1\ClassFeeController as Api;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Payments\ClassFeeService;
use App\Services\Payments\ReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Web: pay class fees (find the student -> tick months / days -> receipt). */
class ClassFeeController extends Controller
{
    public function __construct(private ClassFeeService $fees, private ReceiptService $receipts) {}

    public function index(Request $request): View
    {
        $student = $request->integer('student') ? Student::query()->with('grade')->find($request->integer('student')) : null;

        return view('payments.index', [
            'start' => $student ? $this->studentJson($student) : null,
            'methods' => ClassFeeService::METHODS,
            'clientUuid' => (string) Str::uuid(),
        ]);
    }

    /** GET /payments/student/{id}: the student + fees (JSON for the page) */
    public function student(int $student): JsonResponse
    {
        return response()->json($this->studentJson(Student::query()->with('grade')->findOrFail($student)));
    }

    /** POST /payments (JSON): receipt + the paper to print */
    public function store(Request $request): JsonResponse
    {
        $data = Api::validated($request);
        $student = Student::query()->findOrFail($data['student_id']);
        $receipt = $this->fees->pay($student, $data['items'], $data['payment_method'] ?? 'cash', $data['reference_no'] ?? null, $data['client_uuid'], $request->user());
        $paper = $this->receipts->toApi($receipt->loadMissing('items', 'student'));

        return response()->json([
            'receipt' => $paper,
            'html' => view('receipts._paper', ['receipt' => $paper])->render(),
            'url' => route('receipts.show', $receipt->id),
            'student' => $this->studentJson($student->fresh('grade')),
            'next_uuid' => (string) Str::uuid(),
        ]);
    }

    public function tute(Request $request, int $student): JsonResponse
    {
        $data = $request->validate(['category_id' => ['required', 'integer'], 'month' => ['required', 'date_format:Y-m']]);
        $model = Student::query()->with('grade')->findOrFail($student);
        $this->fees->giveTute($model, (int) $data['category_id'], $data['month'], $request->user());

        return response()->json($this->studentJson($model));
    }

    private function studentJson(Student $s): array
    {
        return [
            'student' => [
                'id' => $s->id,
                'name' => $s->initial_name,
                'card' => $s->card_number,
                'grade' => $s->grade?->name,
                'photo' => $s->hasPhoto() ? route('students.photo', $s->id).'?v='.$s->photo_updated_at->timestamp : null,
            ],
            'classes' => $this->fees->status($s),
        ];
    }
}
