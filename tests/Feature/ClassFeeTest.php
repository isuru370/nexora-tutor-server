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

class ClassFeeTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private array $theory;

    private array $revision;

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2027-01-05 10:00');

        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $this->teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($this->teacher);

        // Theory: monthly, Saturdays.  Revision: pay per class day, Sundays.
        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [
                [
                    'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-03',
                    'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                    'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
                ],
                [
                    'name' => 'Revision', 'fee_type' => 'weekly', 'start_month' => '2027-01', 'end_month' => '2027-03',
                    'schedules' => [['day_of_week' => 7, 'start_time' => '08:00', 'end_time' => '10:00']],
                    'fee_options' => [['name' => 'Day', 'amount' => 500]],
                ],
            ],
        ])->assertCreated()->json('data');
        [$this->theory, $this->revision] = $class['categories'];
    }

    public function test_monthly_fees_no_advance_tute_and_paid_once(): void
    {
        $id = $this->student('ST001', 'K. Perera');
        $theory = $this->enroll($id, $this->theory);

        // From the month he joined (January); February and March are not shown yet (no advance)
        $this->getJson("/api/v1/students/{$id}/fees")->assertOk()
            ->assertJsonPath('data.0.fee_type', 'monthly')
            ->assertJsonPath('data.0.amount', fn ($v) => (float) $v === 2000.0)
            ->assertJsonPath('data.0.months.0.month', '2027-01')
            ->assertJsonPath('data.0.months.0.status', 'due')
            ->assertJsonCount(1, 'data.0.months')
            ->assertJsonPath('data.0.due', 1);

        // February cannot be paid in advance
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $theory, 'month' => '2027-02']],
        ])->assertStatus(422);

        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id,
            'payment_method' => 'bank_transfer', 'reference_no' => 'TX-991',
            'items' => [
                ['enrollment_id' => $theory, 'month' => '2027-01'],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.receipt_no', 'RCE-00001')
            ->assertJsonPath('data.total', fn ($v) => (float) $v === 2000.0)
            ->assertJsonPath('data.payment_method', 'bank_transfer')
            ->assertJsonPath('data.reference_no', 'TX-991')
            ->assertJsonPath('data.items.0.description', 'Grade 11 Maths · Theory · January 2027')
            ->assertJsonPath('data.items.0.fee_month', '2027-01');

        $this->getJson("/api/v1/students/{$id}/fees")
            ->assertJsonPath('data.0.months.0.status', 'paid')
            ->assertJsonPath('data.0.months.0.receipt_no', 'RCE-00001')
            ->assertJsonPath('data.0.months.0.tute', false)
            ->assertJsonPath('data.0.last_paid', 'January 2027');

        // Paid once
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $theory, 'month' => '2027-01']],
        ])->assertStatus(422)->assertJsonPath('errors.items.0', 'Grade 11 Maths · Theory: January 2027 is already paid (RCE-00001).');

        // A phone without internet also took January: saved (money taken) and shown as a duplicate
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'offline_receipt_no' => 'OFF-A7K2-0001', 'paid_at' => '2027-01-05T09:00:00+05:30',
            'items' => [['enrollment_id' => $theory, 'month' => '2027-01']],
        ])->assertCreated()
            ->assertJsonPath('data.offline_receipt_no', 'OFF-A7K2-0001')
            ->assertJsonPath('data.items.0.duplicate', true);
        \App\Models\Receipt::query()->withoutGlobalScope('tenant')->where('offline_receipt_no', 'OFF-A7K2-0001')->first()->forceFill(['cancelled_at' => now(), 'cancel_reason' => 'Paid twice'])->save();

        // Every student's fees for the phone's offline copy
        $this->getJson('/api/v1/fees')->assertOk()->assertJsonPath("data.{$id}.0.months.0.status", 'paid');

        // Not a month of this class
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $theory, 'month' => '2027-06']],
        ])->assertStatus(422);

        // Tute for January later
        $this->postJson("/api/v1/students/{$id}/tutes", ['category_id' => $this->theory['id'], 'month' => '2027-01'])
            ->assertOk()->assertJsonPath('data.0.months.0.tute', true);

        // Attendance shows the fee
        $this->at('2027-01-09 08:30');
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])
            ->assertJsonPath('classes.0.fee.paid', true)
            ->assertJsonPath('classes.0.fee.label', 'January fee paid');

        // Cancel the receipt: January is not paid again
        $receipt = \App\Models\Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
        app(\App\Services\Payments\ReceiptService::class)->cancel($receipt, $this->teacher, 'Wrong');
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertJsonPath('classes.0.fee.label', 'January fee not paid');
    }

    public function test_per_class_day_fee_and_free_card(): void
    {
        $id = $this->student('ST001', 'K. Perera');
        $revision = $this->enroll($id, $this->revision);
        $freeId = $this->student('ST002', 'N. Silva');
        $free = $this->enroll($freeId, $this->theory, free: true);

        // Came on Sunday 10 Jan
        $this->at('2027-01-10 08:30');
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'class_category_id' => $this->revision['id'], 'date' => '2027-01-10',
        ])->assertCreated();
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertJsonPath('classes.0.fee.label', "Today's fee not paid");

        $day = $this->getJson("/api/v1/students/{$id}/fees")
            ->assertJsonPath('data.0.fee_type', 'per_class')
            ->assertJsonPath('data.0.days.0.status', 'due')
            ->json('data.0.days.0');

        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $revision, 'session_id' => $day['session_id']]],
        ])->assertCreated()->assertJsonPath('data.items.0.description', 'Grade 11 Maths · Revision · Sun 10 Jan 2027');

        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $revision, 'session_id' => $day['session_id']]],
        ])->assertStatus(422);

        // A day he did not come cannot be paid
        $other = DB::table('class_sessions')->where('class_category_id', $this->revision['id'])->whereDate('date', '2027-01-17')->value('id');
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $revision, 'session_id' => $other]],
        ])->assertStatus(422);

        // Free card: nothing to pay
        $this->getJson("/api/v1/students/{$freeId}/fees")->assertJsonPath('data.0.free_card', true)->assertJsonPath('data.0.months.0.status', 'free');
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $freeId, 'items' => [['enrollment_id' => $free, 'month' => '2027-01']],
        ])->assertStatus(422);
    }

    public function test_no_attendance_rule_and_sms(): void
    {
        $id = $this->student('ST001', 'K. Perera');
        $theory = $this->enroll($id, $this->theory);
        $this->putJson('/api/v1/me/settings', ['payment_no_attendance' => true])->assertOk()->assertJsonPath('tenant.settings.payment_no_attendance', true);

        // March: never came in Jan or Feb
        $this->at('2027-03-02 10:00');
        $this->getJson("/api/v1/students/{$id}/fees")
            ->assertJsonPath('data.0.months.0.status', 'no_attendance')
            ->assertJsonPath('data.0.months.1.status', 'no_attendance')
            ->assertJsonPath('data.0.months.2.status', 'due')
            ->assertJsonPath('data.0.due', 1);
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $theory, 'month' => '2027-01']],
        ])->assertCreated(); // only a warning in the app

        // Class fee SMS (its own switch)
        $this->teacher->tenant->forceFill(['sms_sender_name' => 'SamanMaths', 'sms_sender_status' => 'approved'])->save();
        $this->putJson('/api/v1/me/settings', ['sms_class_fee' => true])->assertOk();
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'items' => [['enrollment_id' => $theory, 'month' => '2027-03']],
        ])->assertCreated()->assertJsonPath('data.sms_status', 'sent');
        $this->assertStringContainsString('March 2027', end($this->sms->sent)['message']);
    }

    public function test_web_pay_page(): void
    {
        $id = $this->student('ST001', 'K. Perera');
        $theory = $this->enroll($id, $this->theory);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->teacher);

        $this->get('/payments')->assertOk()->assertSee('Class fees');
        $this->get("/payments?student={$id}")->assertOk()->assertSee('K. Perera');
        $this->getJson("/payments/student/{$id}")->assertJsonPath('classes.0.months.0.label', 'January 2027');

        $this->postJson('/payments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'payment_method' => 'cash',
            'items' => [['enrollment_id' => $theory, 'month' => '2027-01', 'tute' => true]],
        ])->assertOk()
            ->assertJsonPath('receipt.receipt_no', 'RCE-00001')
            ->assertJsonPath('student.classes.0.months.0.status', 'paid')
            ->assertJsonPath('html', fn ($h) => str_contains($h, 'January 2027'));

        $this->get('/receipts?type=class_fee')->assertSee('RCE-00001')->assertSee('Class fee');
        $this->get('/settings')->assertSee('No attendance, no fee');
    }

    private function student(string $card, string $name): int
    {
        return DB::table('students')->insertGetId([
            'tenant_id' => $this->teacher->tenant_id, 'client_uuid' => (string) Str::uuid(), 'card_number' => $card,
            'initial_name' => $name, 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function enroll(int $studentId, array $category, bool $free = false): int
    {
        return $this->postJson('/api/v1/enrollments', array_filter([
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId, 'class_category_id' => $category['id'],
            'fee_option_id' => $free ? null : $category['fee_options'][0]['id'], 'free_card' => $free ?: null,
        ], fn ($v) => $v !== null))->assertCreated()->json('data.id');
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Colombo'));
    }
}
