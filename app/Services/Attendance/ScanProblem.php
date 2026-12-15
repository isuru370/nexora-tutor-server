<?php

namespace App\Services\Attendance;

use App\Models\Student;
use Illuminate\Validation\ValidationException;

/**
 * A card was scanned but nothing can be marked. The app shows a screen for
 * each reason instead of a red error:
 *   not_found     -> "Register the student"
 *   inactive      -> the student is switched off
 *   not_enrolled  -> "Add to a class"
 *   no_class      -> "No class today" (+ the next class day)
 *   cancelled     -> today's class is cancelled
 */
class ScanProblem extends ValidationException
{
    public function __construct(
        public string $reason,
        string $message,
        public ?Student $student = null,
        public ?array $next = null,
    ) {
        $validator = validator([], []);
        $validator->errors()->add('card', $message);
        parent::__construct($validator);
    }
}
