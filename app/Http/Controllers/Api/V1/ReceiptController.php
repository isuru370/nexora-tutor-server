<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Models\Student;
use App\Services\Payments\ReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 *   GET  /api/v1/students/{id}/admissions    active admissions + paid or not
 *   POST /api/v1/receipts/admissions         pay admissions (works for offline sync)
 *        {client_uuid, student_id | student_client_uuid, items: [{admission_id, amount}],
 *         offline_receipt_no?, paid_at?}
 *   GET  /api/v1/receipts?student_id=        receipts (newest first)
 *   GET  /api/v1/receipts/{id}
 */
class ReceiptController extends Controller
{
    public function __construct(protected ReceiptService $receipts)
    {
    }

    public function studentAdmissions(int $student): JsonResponse
    {
        $model = Student::query()->findOrFail($student);

        return response()->json(['data' => $this->receipts->admissionsFor($model)]);
    }

    /** GET /api/v1/admissions/unpaid?search=  students who still owe admissions */
    public function unpaid(Request $request): JsonResponse
    {
        $rows = $this->receipts->unpaidAdmissions($request->string('search')->toString());

        return response()->json([
            'data' => array_map(fn (array $row) => [
                'student' => (new \App\Http\Resources\StudentResource($row['student']))->resolve($request),
                'admissions' => $row['admissions']->map->toApi()->values(),
                'total' => $row['total'],
            ], $rows),
            'students' => count($rows),
            'total' => array_sum(array_column($rows, 'total')),
        ]);
    }

    public function payAdmissions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'student_id' => ['nullable', 'integer', 'required_without:student_client_uuid'],
            'student_client_uuid' => ['nullable', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.admission_id' => ['required', 'integer'],
            'items.*.amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'offline_receipt_no' => ['nullable', 'string', 'max:30'],
            'paid_at' => ['nullable', 'date'],
        ], ['items.required' => 'Tick at least one admission.']);

        // A student added offline is found by the phone's id
        $student = isset($data['student_id'])
            ? Student::query()->findOrFail($data['student_id'])
            : Student::query()->where('client_uuid', $data['student_client_uuid'])->firstOrFail();

        $receipt = $this->receipts->payAdmissions(
            $student,
            $data['items'],
            $data['client_uuid'],
            $request->user(),
            $data['offline_receipt_no'] ?? null,
            isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : null,
        );

        return response()->json(['data' => $this->payload($receipt)], $receipt->wasRecentlyCreated ? 201 : 200);
    }

    public function index(Request $request): JsonResponse
    {
        $receipts = Receipt::query()
            ->with('items', 'student')
            ->when($request->filled('student_id'), fn ($q) => $q->where('student_id', $request->integer('student_id')))
            ->latest('id')
            ->limit(200)
            ->get();

        $duplicates = $this->receipts->duplicates($receipts);

        return response()->json(['data' => $receipts->map(fn (Receipt $r) => $this->receipts->toApi($r, $duplicates))->values()]);
    }

    public function show(int $receipt): JsonResponse
    {
        return response()->json(['data' => $this->payload(Receipt::query()->findOrFail($receipt))]);
    }

    private function payload(Receipt $receipt): array
    {
        $receipt->loadMissing('items', 'student');

        return $this->receipts->toApi($receipt, $this->receipts->duplicates(collect([$receipt])));
    }
}
