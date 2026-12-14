<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClassCategory;
use App\Models\Enrollment;
use App\Models\FeeOption;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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

        if ($existing = Enrollment::query()->where('client_uuid', $data['client_uuid'])->first()) {
            return response()->json(['data' => $existing->toApi()]);
        }

        // A student added offline is found by the phone's id
        $student = isset($data['student_id'])
            ? Student::query()->findOrFail($data['student_id'])
            : Student::query()->where('client_uuid', $data['student_client_uuid'])->firstOrFail();

        $category = ClassCategory::query()->findOrFail($data['class_category_id']);
        $freeCard = (bool) ($data['free_card'] ?? false);

        $feeOption = null;
        if (! $freeCard) {
            $feeOption = isset($data['fee_option_id'])
                ? FeeOption::query()->where('class_category_id', $category->id)->find($data['fee_option_id'])
                : null;

            if (! $feeOption) {
                throw ValidationException::withMessages(['fee_option_id' => 'Choose a fee option of this category (or turn on Free card).']);
            }
        }

        if (Enrollment::query()->where('student_id', $student->id)->where('class_category_id', $category->id)->exists()) {
            throw ValidationException::withMessages([
                'class_category_id' => $student->initial_name.' is already in '.$category->name.' of this class.',
            ]);
        }

        $enrollment = Enrollment::create([
            'client_uuid' => $data['client_uuid'],
            'student_id' => $student->id,
            'tutor_class_id' => $category->tutor_class_id,
            'class_category_id' => $category->id,
            'fee_option_id' => $feeOption?->id,
            'free_card' => $freeCard,
            'added_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $enrollment->toApi()], 201);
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
            'data' => Enrollment::query()
                ->where('student_id', $model->id)
                ->with('tutorClass', 'category', 'feeOption')
                ->latest('id')
                ->get()
                ->map->toApi()
                ->values(),
        ]);
    }
}
