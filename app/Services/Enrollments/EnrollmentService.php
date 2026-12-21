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

    /**
     * Change the student's fee in this class: another fee option (Normal ->
     * Half) or a free card on / off. It counts from today: payments from now
     * use the new fee; months and class days before today keep the old free
     * card setting.
     */
    public function changeFee(Enrollment $enrollment, ?int $feeOptionId, bool $freeCard): Enrollment
    {
        $feeOption = $feeOptionId
            ? FeeOption::query()->where('class_category_id', $enrollment->class_category_id)->find($feeOptionId)
            : null;
        if ($feeOptionId && ! $feeOption) {
            throw ValidationException::withMessages(['fee_option_id' => 'Choose a fee option of this class.']);
        }
        if (! $freeCard && ! $feeOption) {
            throw ValidationException::withMessages(['fee_option_id' => 'Choose a fee option (or turn on Free card).']);
        }

        $changes = [
            // A free card keeps the old option: its amount is used for dues from before
            'fee_option_id' => $feeOption?->id ?? $enrollment->fee_option_id,
            'free_card' => $freeCard,
        ];
        if ($freeCard !== (bool) $enrollment->free_card) {
            $changes['fee_from'] = now(\App\Services\Reports\Reports::tz())->toDateString();
            $changes['was_free'] = (bool) $enrollment->free_card;
        }
        $enrollment->update($changes);

        return $enrollment->fresh(['tutorClass', 'category', 'feeOption']);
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
