<?php

namespace App\Services\Enrollments;

use App\Models\ClassCategory;
use App\Models\Enrollment;
use App\Models\FeeOption;
use App\Models\Student;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Add a student to a class category (app and web).
 * A fee option of that category, or a free card. Once per category.
 */
class EnrollmentService
{
    public function enroll(Student $student, int $categoryId, ?int $feeOptionId, bool $freeCard, string $clientUuid, ?User $by = null): Enrollment
    {
        if ($existing = Enrollment::query()->where('client_uuid', $clientUuid)->first()) {
            return $existing;
        }

        // Another tutor's category: not found
        $category = ClassCategory::query()->findOrFail($categoryId);
        if (! $category->is_active) {
            throw ValidationException::withMessages(['class_category_id' => $category->name.' was removed from this class.']);
        }

        $feeOption = null;
        if (! $freeCard) {
            $feeOption = $feeOptionId
                ? FeeOption::query()->where('class_category_id', $category->id)->find($feeOptionId)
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

        return Enrollment::create([
            'client_uuid' => $clientUuid,
            'student_id' => $student->id,
            'tutor_class_id' => $category->tutor_class_id,
            'class_category_id' => $category->id,
            'fee_option_id' => $feeOption?->id,
            'free_card' => $freeCard,
            'added_by' => $by?->id,
        ]);
    }

    /** The student's classes, newest first */
    public function forStudent(Student $student)
    {
        return Enrollment::query()
            ->where('student_id', $student->id)
            ->with('tutorClass', 'category', 'feeOption')
            ->latest('id')
            ->get();
    }
}
