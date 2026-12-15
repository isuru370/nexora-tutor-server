<?php

namespace App\Services\Attendance;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sms\SmsService;
use App\Support\CardNumber;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * QR attendance (same rules as the old Nexora system):
 *
 *   scan  card -> student -> classes the student is in -> today's class days
 *         -> which are open now: from <before> minutes before the start
 *            until <after> minutes after the end (tutor settings, 60 / 0),
 *            or any time with "no time limit".
 *   mark  one row per student per class day ("Already marked" the 2nd time).
 *         Works for marks made offline: the phone sends the category and
 *         the day, the server finds the class day and checks the time the
 *         phone marked it.
 */
class AttendanceService
{
    public function tenant(): Tenant
    {
        return Tenant::query()->findOrFail(app(TenantContext::class)->id());
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('services.nexora.timezone', 'Asia/Colombo'));
    }

    /** Is attendance open at $at for this class day? */
    public function isOpen(Tenant $tenant, ClassSession $session, CarbonImmutable $at): bool
    {
        if ($tenant->attendance_no_time_limit) {
            return true;
        }

        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $date = $session->date->toDateString();
        $start = CarbonImmutable::parse($date.' '.substr((string) $session->start_time, 0, 5), $tz);
        $end = CarbonImmutable::parse($date.' '.substr((string) $session->end_time, 0, 5), $tz);

        return $at->setTimezone($tz)->betweenIncluded(
            $start->subMinutes((int) ($tenant->attendance_before_minutes ?? 60)),
            $end->addMinutes((int) ($tenant->attendance_after_minutes ?? 0)),
        );
    }

    /**
     * @return array{student: Student, classes: array<int, array<string, mixed>>}
     */
    public function scan(string $card): array
    {
        $number = CardNumber::normalize($card);
        $student = $number ? Student::query()->with('grade')->where('card_number', $number)->first() : null;

        if (! $student) {
            throw new ScanProblem('not_found', 'No student has this card.');
        }

        // Inactive (60 days away, or switched off): came back, so active again
        $reactivated = ! $student->is_active;
        $student->activate();

        $enrollments = Enrollment::query()
            ->with('feeOption', 'category')
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->get()
            ->keyBy('class_category_id');

        if ($enrollments->isEmpty()) {
            throw new ScanProblem('not_enrolled', $student->initial_name.' is not in any class yet.', $student);
        }

        $today = ClassSession::today();
        $sessions = ClassSession::query()
            ->with('tutorClass:id,name', 'category:id,name')
            ->whereOnDay('date', $today)
            ->whereIn('class_category_id', $enrollments->keys())
            ->orderBy('start_time')
            ->get();

        if ($sessions->where('status', '!=', ClassSession::CANCELLED)->isEmpty()) {
            $empty = $sessions->isEmpty();
            throw new ScanProblem(
                $empty ? 'no_class' : 'cancelled',
                $empty ? $student->initial_name.' has no class today.' : $student->initial_name."'s class today is cancelled.",
                $student,
                $this->nextClass($enrollments->keys()->all(), $today),
            );
        }

        $tenant = $this->tenant();
        $now = self::now();
        $marked = Attendance::query()
            ->where('student_id', $student->id)
            ->whereIn('class_session_id', $sessions->pluck('id'))
            ->pluck('marked_at', 'class_session_id');

        $classes = $sessions->where('status', '!=', ClassSession::CANCELLED)->map(function (ClassSession $s) use ($enrollments, $tenant, $now, $marked, $student) {
            $enrollment = $enrollments->get($s->class_category_id);

            return [
                'session' => $s->toApi(),
                'enrollment' => [
                    'id' => $enrollment->id,
                    'fee_option_name' => $enrollment->feeOption?->name,
                    'amount' => $enrollment->free_card ? 0.0 : (float) ($enrollment->feeOption?->amount ?? 0),
                    'free_card' => $enrollment->free_card,
                ],
                'open' => $this->isOpen($tenant, $s, $now),
                'already_marked' => $marked->has($s->id),
                'marked_at' => $marked->has($s->id) ? Carbon::parse($marked->get($s->id))->toIso8601String() : null,
                'month_count' => $this->monthCount($student->id, $s->class_category_id, $now),
                // Class days held this month so far (today included)
                'month_days' => $this->monthDays($s->class_category_id, $now),
                // Class fee of this day / month: paid or not
                'fee' => app(\App\Services\Payments\ClassFeeService::class)->feeFor($enrollment, $s),
            ];
        })->values()->all();

        return ['student' => $student, 'classes' => $classes, 'reactivated' => $reactivated];
    }

    /**
     * @return array{attendance: Attendance, already_marked: bool, month_count: int}
     */
    public function mark(
        string $clientUuid,
        Student $student,
        ?int $sessionId,
        ?int $categoryId,
        ?string $date,
        string $method,
        ?CarbonImmutable $markedAt,
        bool $offline,
        ?User $by,
    ): array {
        if ($done = Attendance::query()->where('client_uuid', $clientUuid)->with('session.tutorClass', 'session.category')->first()) {
            return ['attendance' => $done, 'already_marked' => false, 'month_count' => $this->monthCount($done->student_id, $done->class_category_id, self::now())];
        }

        $session = $sessionId
            ? ClassSession::query()->find($sessionId)
            : ClassSession::query()
                ->where('class_category_id', $categoryId)
                ->whereOnDay('date', $date ?? ClassSession::today())
                ->orderByRaw("CASE WHEN status = 'scheduled' THEN 0 ELSE 1 END")
                ->orderBy('start_time')
                ->first();

        if (! $session) {
            throw ValidationException::withMessages(['class_session_id' => 'There is no class on that day.']);
        }

        // Cancelled by the tutor: no. Closed by itself with no attendance: a late
        // attendance (phone synced) is taken and the day becomes completed.
        if ($session->status === ClassSession::CANCELLED && ! $session->auto_cancelled) {
            throw ValidationException::withMessages(['class_session_id' => 'This class day is cancelled.']);
        }

        $enrollment = Enrollment::query()
            ->where('student_id', $student->id)
            ->where('class_category_id', $session->class_category_id)
            ->where('is_active', true)
            ->first();

        if (! $enrollment) {
            throw ValidationException::withMessages(['student_id' => $student->initial_name.' is not in this class.']);
        }

        // An inactive student came (e.g. marked offline on the phone): active again
        $student->activate();

        // "Already marked": the same student, the same class day
        if ($existing = Attendance::query()->where('student_id', $student->id)->where('class_session_id', $session->id)->first()) {
            return ['attendance' => $existing->load('session.tutorClass', 'session.category'), 'already_marked' => true,
                'month_count' => $this->monthCount($student->id, $session->class_category_id, self::now())];
        }

        $tenant = $this->tenant();
        $at = $markedAt && $markedAt->lessThanOrEqualTo(self::now()) ? $markedAt : self::now();

        if (! $this->isOpen($tenant, $session, $at)) {
            throw ValidationException::withMessages(['class_session_id' => 'Attendance is not open for this class now.']);
        }

        $attendance = Attendance::create([
            'client_uuid' => $clientUuid,
            'student_id' => $student->id,
            'class_session_id' => $session->id,
            'tutor_class_id' => $session->tutor_class_id,
            'class_category_id' => $session->class_category_id,
            'enrollment_id' => $enrollment->id,
            'marked_at' => $at->utc(),
            'method' => $method,
            'offline' => $offline,
            'marked_by' => $by?->id,
        ]);
        if ($session->auto_cancelled) {
            app(\App\Services\Schedule\CloseClassDays::class)->close($session, true);
        }
        $attendance->load('session.tutorClass', 'session.category');

        $this->smsParent($tenant, $student, $attendance);

        return ['attendance' => $attendance, 'already_marked' => false,
            'month_count' => $this->monthCount($student->id, $session->class_category_id, self::now())];
    }

    /** Days present this month in this category */
    /** Class days of this category this month up to today (not cancelled) */
    public function monthDays(int $categoryId, CarbonImmutable $now): int
    {
        return ClassSession::query()
            ->where('class_category_id', $categoryId)
            ->where('status', '!=', ClassSession::CANCELLED)
            ->whereOnDay('date', '>=', $now->startOfMonth()->toDateString())
            ->whereOnDay('date', '<=', $now->toDateString())
            ->count();
    }

    /** The next class day after today of these categories */
    private function nextClass(array $categoryIds, $today): ?array
    {
        $s = ClassSession::query()
            ->with('tutorClass:id,name', 'category:id,name')
            ->whereIn('class_category_id', $categoryIds)
            ->where('status', '!=', ClassSession::CANCELLED)
            ->whereOnDay('date', '>', is_string($today) ? $today : $today->toDateString())
            ->orderBy('date')->orderBy('start_time')
            ->first();

        return $s ? [
            'class_name' => $s->tutorClass?->name,
            'category_name' => $s->category?->name,
            'date' => $s->date->toDateString(),
            'start_time' => substr((string) $s->start_time, 0, 5),
            'end_time' => substr((string) $s->end_time, 0, 5),
        ] : null;
    }

    public function monthCount(int $studentId, int $categoryId, CarbonImmutable $now): int
    {
        return Attendance::query()
            ->where('student_id', $studentId)
            ->where('class_category_id', $categoryId)
            ->whereBetween('marked_at', [$now->startOfMonth()->utc(), $now->endOfMonth()->utc()])
            ->count();
    }

    public function toApi(Attendance $a, bool $already, int $monthCount): array
    {
        return [
            'id' => $a->id,
            'client_uuid' => $a->client_uuid,
            'student_id' => $a->student_id,
            'session' => $a->session?->toApi(),
            'marked_at' => $a->marked_at?->toIso8601String(),
            'method' => $a->method,
            'already_marked' => $already,
            'month_count' => $monthCount,
            'sms_status' => $a->sms_status,
        ];
    }

    private function smsParent(Tenant $tenant, Student $student, Attendance $attendance): void
    {
        if (! $tenant->sms_attendance || ! $tenant->canSendSms() || ! $student->guardian_mobile) {
            return;
        }

        $session = $attendance->session;
        $message = sprintf(
            '%s: %s attended %s (%s) on %s at %s.',
            $tenant->name,
            $student->initial_name,
            $session?->tutorClass?->name,
            $session?->category?->name,
            $attendance->marked_at->setTimezone(config('services.nexora.timezone', 'Asia/Colombo'))->format('d M'),
            $attendance->marked_at->setTimezone(config('services.nexora.timezone', 'Asia/Colombo'))->format('h:i A'),
        );

        try {
            $result = app(SmsService::class)->withSender($tenant->sms_sender_name)->send($student->guardian_mobile, $message);
            $status = $result['success'] ? 'sent' : 'failed';
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
        }

        $attendance->forceFill(['sms_status' => $status])->saveQuietly();
    }

    /**
     * Parents of the students in a category (for schedule SMS).
     *
     * @return Collection<int, string>
     */
    public static function parentsOf(int $categoryId): Collection
    {
        return Student::query()
            ->where('is_active', true)
            ->whereIn('id', Enrollment::query()->where('class_category_id', $categoryId)->where('is_active', true)->select('student_id'))
            ->whereNotNull('guardian_mobile')
            ->pluck('guardian_mobile')
            ->unique()
            ->values();
    }
}
