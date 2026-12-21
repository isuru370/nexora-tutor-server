<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\Student;
use App\Services\Enrollments\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Add a student to a class category.
 *
 *   POST /api/v1/enrollments
 *        {client_uuid, student_id | student_client_uuid, class_category_id,
 *         fee_option_id (not with free_card), free_card}
 *   GET  /api/v1/students/{id}/enrollments
 *
 * Same client_uuid twice = the same row (offline sync). A student is in a
 * category only once.
 */
class EnrollmentController extends Controller
{
    public function __construct(private EnrollmentService $enrollments) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'student_id' => ['nullable', 'integer', 'required_without:student_client_uuid'],
            'student_client_uuid' => ['nullable', 'uuid'],
            'class_category_id' => ['required', 'integer'],
            'fee_option_id' => ['nullable', 'integer'],
            'free_card' => ['nullable', 'boolean'],
        ]);

        $existed = Enrollment::query()->where('client_uuid', $data['client_uuid'])->exists();

        // A student added offline is found by the phone's id
        $student = isset($data['student_id'])
            ? Student::query()->findOrFail($data['student_id'])
            : Student::query()->where('client_uuid', $data['student_client_uuid'])->firstOrFail();

        $enrollment = $this->enrollments->enroll(
            $student,
            (int) $data['class_category_id'],
            isset($data['fee_option_id']) ? (int) $data['fee_option_id'] : null,
            (bool) ($data['free_card'] ?? false),
            $data['client_uuid'],
            $request->user(),
        );

        if ($existed) {
            return response()->json(['data' => $enrollment->toApi()]);
        }

        return response()->json(['data' => $enrollment->toApi()], 201);
    }

    /**
     * PUT /api/v1/enrollments/{id}  {fee_option_id, free_card}
     * Change the fee (counts from today).
     */
    public function update(Request $request, int $enrollment): JsonResponse
    {
        $data = $request->validate([
            'fee_option_id' => ['nullable', 'integer'],
            'free_card' => ['required', 'boolean'],
        ]);
        $model = Enrollment::query()->where('is_active', true)->findOrFail($enrollment);

        return response()->json(['data' => $this->enrollments->changeFee(
            $model, isset($data['fee_option_id']) ? (int) $data['fee_option_id'] : null, (bool) $data['free_card'],
        )->toApi()]);
    }

    /** GET /api/v1/enrollments  every active one (the phone keeps a copy for offline attendance) */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Enrollment::query()
                ->where('enrollments.is_active', true)
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->get(['enrollments.id', 'enrollments.student_id', 'students.client_uuid as student_client_uuid',
                    'enrollments.tutor_class_id', 'enrollments.class_category_id', 'enrollments.free_card'])
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'student_id' => $e->student_id,
                    'student_client_uuid' => $e->student_client_uuid,
                    'class_id' => $e->tutor_class_id,
                    'category_id' => $e->class_category_id,
                    'free_card' => (bool) $e->free_card,
                ])->values(),
        ]);
    }

    public function forStudent(int $student): JsonResponse
    {
        $model = Student::query()->findOrFail($student);

        return response()->json([
            'data' => $this->enrollments->forStudent($model)
                ->map->toApi()
                ->values(),
        ]);
    }
}
