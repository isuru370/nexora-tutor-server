<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private array $class;

    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = $this->teacher();
        Sanctum::actingAs($this->teacher);

        // Saturdays 08:00 - 10:00 in January 2027
        $this->class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-01',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data');

        $this->studentId = DB::table('students')->insertGetId([
            'tenant_id' => $this->teacher->tenant_id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_scan_mark_and_already_marked(): void
    {
        $this->enroll();
        $this->at('2027-01-09 07:30'); // 30 minutes before the class

        $scan = $this->postJson('/api/v1/attendance/scan', ['card' => '{"name":"nexora_tutor","qr_code":"ST001"}'])
            ->assertOk()
            ->assertJsonPath('student.initial_name', 'K. Perera')
            ->assertJsonPath('classes.0.session.class_name', 'Grade 11 Maths')
            ->assertJsonPath('classes.0.open', true)
            ->assertJsonPath('classes.0.already_marked', false)
            ->assertJsonPath('classes.0.enrollment.fee_option_name', 'Normal')
            ->json('classes.0');

        $this->postJson('/api/v1/attendance', [
            'client_uuid' => $uuid = (string) Str::uuid(),
            'student_id' => $this->studentId,
            'class_session_id' => $scan['session']['id'],
        ])->assertCreated()
            ->assertJsonPath('data.already_marked', false)
            ->assertJsonPath('data.month_count', 1)
            ->assertJsonPath('data.sms_status', null); // SMS off

        // The phone sent it twice: one row
        $this->postJson('/api/v1/attendance', ['client_uuid' => $uuid, 'student_id' => $this->studentId, 'class_session_id' => $scan['session']['id']])
            ->assertOk();

        // Scanned again
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertJsonPath('classes.0.already_marked', true);
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId, 'class_session_id' => $scan['session']['id'],
        ])->assertOk()->assertJsonPath('data.already_marked', true);

        $this->assertSame(1, DB::table('attendances')->count());
    }

    public function test_the_time_window_and_no_time_limit(): void
    {
        $this->enroll();

        // 06:30: more than 60 minutes before
        $this->at('2027-01-09 06:30');
        $session = $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])
            ->assertJsonPath('classes.0.open', false)->json('classes.0.session.id');
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId, 'class_session_id' => $session,
        ])->assertStatus(422);

        // 10:01: after the end (0 minutes after)
        $this->at('2027-01-09 10:01');
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertJsonPath('classes.0.open', false);

        // Tutor settings: 30 minutes after, then no time limit
        $this->putJson('/api/v1/me/settings', ['attendance_after_minutes' => 30])->assertOk()
            ->assertJsonPath('tenant.settings.attendance_after_minutes', 30);
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertJsonPath('classes.0.open', true);

        $this->at('2027-01-09 18:00');
        $this->putJson('/api/v1/me/settings', ['attendance_no_time_limit' => true])->assertOk();
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertJsonPath('classes.0.open', true);
    }

    public function test_offline_mark_by_category_and_day_with_sms(): void
    {
        $this->enroll();
        $tenant = $this->teacher->tenant;
        $tenant->forceFill(['sms_sender_name' => 'SamanMaths', 'sms_sender_status' => 'approved', 'sms_balance' => 100])->save();
        $this->putJson('/api/v1/me/settings', ['sms_attendance' => true])->assertOk();

        // Sent at 12:00; marked on the phone at 07:45 (inside the window)
        $this->at('2027-01-09 12:00');
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(),
            'student_client_uuid' => DB::table('students')->where('id', $this->studentId)->value('client_uuid'),
            'class_category_id' => $this->class['categories'][0]['id'],
            'date' => '2027-01-09',
            'marked_at' => '2027-01-09T07:45:00+05:30',
            'offline' => true,
        ])->assertCreated()->assertJsonPath('data.sms_status', 'sent');

        $this->assertSame(1, DB::table('attendances')->where('offline', true)->count());
        $this->assertStringContainsString('K. Perera attended Grade 11 Maths (Theory)', $this->sms->sent[0]['message']);
        $this->assertSame('SamanMaths', $this->sms->sent[0]['sender']);
    }

    public function test_not_in_class_no_class_today_and_cancelled_day(): void
    {
        $this->at('2027-01-09 07:30');
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertStatus(422)->assertJsonValidationErrors('card');

        $this->enroll();
        $this->at('2027-01-10 07:30'); // Sunday
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])
            ->assertStatus(422)->assertJsonPath('errors.card.0', 'K. Perera has no class today.');

        // Cancelled (with schedule SMS to parents)
        $tenant = $this->teacher->tenant;
        $tenant->forceFill(['sms_sender_name' => 'SamanMaths', 'sms_sender_status' => 'approved', 'sms_schedule' => true, 'sms_balance' => 100])->save();
        $this->at('2027-01-09 07:00');
        $day = $this->getJson('/api/v1/sessions?from=2027-01-09&to=2027-01-09')->json('data.0.id');
        $this->postJson("/api/v1/sessions/{$day}/cancel", ['reason' => 'Poya day'])->assertOk();
        $this->assertStringContainsString('Grade 11 Maths Theory class on Sat 09 Jan is cancelled. Poya day', $this->sms->sent[0]['message']);
        $this->assertSame(['94771111111'], $this->sms->sent[0]['to']);

        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])
            ->assertStatus(422)->assertJsonPath('errors.card.0', "K. Perera's class today is cancelled.");

        $this->postJson('/api/v1/attendance/scan', ['card' => 'XX999'])->assertStatus(422);
    }

    public function test_scan_student_in_two_classes_shows_fee_of_each(): void
    {
        $this->enroll();
        // A second class on the same Saturday (same as Grade 9 Theory + Paper)
        $paper = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Paper', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Paper', 'fee_type' => 'weekly', 'start_month' => '2027-01', 'end_month' => '2027-01',
                'schedules' => [['day_of_week' => 6, 'start_time' => '10:30', 'end_time' => '12:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 500]],
            ]],
        ])->assertCreated()->json('data.categories.0');
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId,
            'class_category_id' => $paper['id'], 'fee_option_id' => $paper['fee_options'][0]['id'],
        ])->assertCreated();

        $this->at('2027-01-09 07:30');
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])
            ->assertOk()
            ->assertJsonCount(2, 'classes')
            ->assertJsonPath('classes.0.fee.label', 'January fee not paid')
            ->assertJsonPath('classes.1.fee.label', "Today's fee not paid")
            ->assertJsonPath('classes.0.fee.month', 'January')
            ->assertJsonPath('classes.0.fee.last_paid', null)
            ->assertJsonPath('classes.0.month_days', 2) // Jan 2 and Jan 9
            ->assertJsonPath('classes.0.month_count', 0);
    }

    public function test_scan_reasons_for_the_app_screens(): void
    {
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ZZ999'])
            ->assertStatus(422)->assertJsonPath('reason', 'not_found')->assertJsonPath('student', null);

        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])
            ->assertStatus(422)->assertJsonPath('reason', 'not_enrolled')->assertJsonPath('student.initial_name', 'K. Perera');

        $this->enroll();
        $this->at('2027-01-05 09:00'); // Tuesday: the class is on Saturdays
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'no_class')
            ->assertJsonPath('message', 'K. Perera has no class today.')
            ->assertJsonPath('next_class.date', '2027-01-09')
            ->assertJsonPath('next_class.start_time', '08:00');
    }

    public function test_student_history_month(): void
    {
        $this->at('2027-01-01 09:00');
        $theory = $this->class['categories'][0];
        $enrollment = $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId,
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId,
            'items' => [['enrollment_id' => $enrollment, 'month' => '2027-01']],
        ])->assertCreated();

        foreach (['2027-01-09', '2027-01-23'] as $day) {
            $this->at($day.' 08:15');
            $session = $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->json('classes.0.session.id');
            $this->postJson('/api/v1/attendance', [
                'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId, 'class_session_id' => $session,
            ])->assertCreated();
        }

        // On the 31st: 5 Saturdays held (2, 9, 16, 23, 30), came on 2
        $this->at('2027-01-31 12:00');
        $this->getJson("/api/v1/students/{$this->studentId}/history?month=2027-01")->assertOk()
            ->assertJsonPath('data.month_label', 'January 2027')
            ->assertJsonPath('data.held', 5)
            ->assertJsonPath('data.present', 2)
            ->assertJsonPath('data.classes.0.class_name', 'Grade 11 Maths')
            ->assertJsonPath('data.classes.0.absent', 3)
            ->assertJsonPath('data.classes.0.percent', 40)
            ->assertJsonPath('data.classes.0.days.1', ['date' => '2027-01-09', 'present' => true])
            ->assertJsonPath('data.payments.0.total', 2000)
            ->assertJsonPath('data.paid', 2000);

        // An empty month
        $this->getJson("/api/v1/students/{$this->studentId}/history?month=2026-11")->assertOk()
            ->assertJsonPath('data.held', 0)->assertJsonPath('data.payments', []);
    }

    private function enroll(): void
    {
        $theory = $this->class['categories'][0];
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId,
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertCreated();
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Colombo'));
    }

    private function teacher(): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
    }
}
