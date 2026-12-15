<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Payments\ClassFeeService;
use App\Services\Payments\ReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Class fees.
 *   GET  /api/v1/students/{id}/fees        classes with months / days, paid or not
 *   POST /api/v1/receipts/class-fees       {client_uuid, student_id, payment_method, reference_no?,
 *                                            items: [{enrollment_id, month: "2027-01", tute?} | {enrollment_id, session_id}]}
 *   POST /api/v1/students/{id}/tutes       {category_id, month}  give a month's tute later
 *   GET  /api/v1/fees                      every student's fees (the phone keeps a copy for offline)
 *   offline payments: + offline_receipt_no, paid_at, student_client_uuid (instead of student_id)
 */
class ClassFeeController extends Controller
{
    public function __construct(private ClassFeeService $fees, private ReceiptService $receipts) {}

    public function show(int $student): JsonResponse
    {
        $model = Student::query()->findOrFail($student);

        return response()->json(['data' => $this->fees->status($model), 'methods' => ClassFeeService::METHODS]);
    }

    public function all(): JsonResponse
    {
        $students = Student::query()->where('is_active', true)
            ->whereHas('enrollments', fn ($q) => $q->where('is_active', true))->get();

        return response()->json([
            'data' => $students->mapWithKeys(fn (Student $s) => [$s->id => $this->fees->status($s)]),
            'methods' => ClassFeeService::METHODS,
        ]);
    }

    public function pay(Request $request): JsonResponse
    {
        $data = self::validated($request);
        $student = isset($data['student_id'])
            ? Student::query()->findOrFail($data['student_id'])
            : Student::query()->where('client_uuid', $data['student_client_uuid'])->firstOrFail();
        $receipt = $this->fees->pay(
            $student, $data['items'], $data['payment_method'] ?? 'cash', $data['reference_no'] ?? null, $data['client_uuid'], $request->user(),
            $data['offline_receipt_no'] ?? null, isset($data['paid_at']) ? \Illuminate\Support\Carbon::parse($data['paid_at']) : null,
        );
        $receipt->loadMissing('items', 'student');

        return response()->json(
            ['data' => $this->receipts->toApi($receipt, $this->receipts->duplicates(collect([$receipt])))],
            $receipt->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function tute(Request $request, int $student): JsonResponse
    {
        $data = $request->validate(['category_id' => ['required', 'integer'], 'month' => ['required', 'date_format:Y-m']]);
        $model = Student::query()->findOrFail($student);
        $this->fees->giveTute($model, (int) $data['category_id'], $data['month'], $request->user());

        return response()->json(['data' => $this->fees->status($model)]);
    }

    public static function validated(Request $request): array
    {
        return $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'student_id' => ['required_without:student_client_uuid', 'nullable', 'integer'],
            'student_client_uuid' => ['required_without:student_id', 'nullable', 'uuid'],
            'offline_receipt_no' => ['nullable', 'string', 'max:30'],
            'paid_at' => ['nullable', 'date'],
            'payment_method' => ['nullable', Rule::in(array_keys(ClassFeeService::METHODS))],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'items' => ['required', 'array', 'min:1', 'max:60'],
            'items.*.enrollment_id' => ['required', 'integer'],
            'items.*.month' => ['nullable', 'date_format:Y-m'],
            'items.*.session_id' => ['nullable', 'integer'],
            'items.*.tute' => ['nullable', 'boolean'],
        ], ['items.required' => 'Tick at least one month or day.']);
    }
}
