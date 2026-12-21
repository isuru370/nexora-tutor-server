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

/** The phone's simple reports, and changing a student's fee */
class PhoneReportsTest extends TestCase
{
    use RefreshDatabase;

    private array $category;

    /** @var array<string, int> name -> enrollment id */
    private array $enrolled = [];

    /** @var array<string, int> name -> student id */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->at('2027-01-01 09:00');
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        Sanctum::actingAs(User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh());

        // Saturdays 08:00 - 10:00, January to March 2027
        $this->category = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-03',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000], ['name' => 'Half', 'amount' => 1000]],
            ]],
        ])->assertCreated()->json('data.categories.0');

        foreach (['A. Silva' => 'ST001', 'B. Perera' => 'ST002'] as $name => $card) {
            $this->students[$name] = DB::table('students')->insertGetId([
                'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => $card,
                'initial_name' => $name, 'gender' => 'male', 'guardian_mobile' => '94771111111',
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->enrolled[$name] = $this->postJson('/api/v1/enrollments', [
                'client_uuid' => (string) Str::uuid(), 'student_id' => $this->students[$name],
                'class_category_id' => $this->category['id'], 'fee_option_id' => $this->category['fee_options'][0]['id'],
            ])->assertCreated()->json('data.id');
        }
    }

    public function test_day_attendance_class_attendance_and_day_collection(): void
    {
        $this->pay('A. Silva', '2027-01');
        $this->mark('2027-01-09', 'ST001');
        $this->mark('2027-01-09', 'ST002');
        $this->mark('2027-01-16', 'ST001');
        $this->at('2027-01-16 12:00');

        $this->getJson('/api/v1/reports/day-attendance?date=2027-01-16')->assertOk()
            ->assertJsonPath('data.date_label', 'Saturday, 16 January 2027')
            ->assertJsonPath('data.classes.0.class_name', 'Grade 11 Maths')
            ->assertJsonPath('data.classes.0.start_time', '08:00')
            ->assertJsonPath('data.classes.0.total', 2)
            ->assertJsonPath('data.classes.0.present', 1)
            ->assertJsonPath('data.classes.0.absent', 1)
            ->assertJsonPath('data.classes.0.percent', 50)
            ->assertJsonPath('data.classes.0.present_students.0.name', 'A. Silva')
            ->assertJsonPath('data.classes.0.present_students.0.time', '08:15')
            ->assertJsonPath('data.classes.0.absent_students.0.name', 'B. Perera');
        $this->getJson('/api/v1/reports/day-attendance?date=2027-01-12')->assertOk()->assertJsonPath('data.classes', []);

        // 2, 9 and 16 held: A came 2, B came 1 (most present first)
        $this->getJson("/api/v1/reports/class-attendance?category={$this->category['id']}&from=2027-01-01&to=2027-01-31")->assertOk()
            ->assertJsonPath('data.days', 3)
            ->assertJsonPath('data.students.0.name', 'A. Silva')
            ->assertJsonPath('data.students.0.present', 2)
            ->assertJsonPath('data.students.0.absent', 1)
            ->assertJsonPath('data.students.1.name', 'B. Perera')
            ->assertJsonPath('data.students.1.percent', 33.3);
        $this->getJson("/api/v1/reports/class-attendance?category={$this->category['id']}&from=2027-01-31&to=2027-01-01")->assertStatus(422);

        $this->getJson('/api/v1/reports/day-collection?date=2027-01-01')->assertOk()
            ->assertJsonPath('data.total', 2000)
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.class_fees', 2000)
            ->assertJsonPath('data.by_method.cash', 2000)
            ->assertJsonPath('data.receipts.0.student.name', 'A. Silva')
            ->assertJsonPath('data.receipts.0.time', '09:00');
        $this->getJson('/api/v1/reports/day-collection?date=2027-01-02')->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_change_fee_counts_from_the_day_it_changes(): void
    {
        $b = $this->enrolled['B. Perera'];
        $months = fn () => collect($this->getJson("/api/v1/students/{$this->students['B. Perera']}/fees")->json('data.0.months'))
            ->pluck('status', 'month')->all();

        // 10 Feb: free card from February
        $this->at('2027-02-10 10:00');
        $this->putJson("/api/v1/enrollments/{$b}", ['free_card' => true])->assertOk()
            ->assertJsonPath('data.free_card', true)->assertJsonPath('data.fee_from', '2027-02-10');
        $this->assertSame(['2027-01' => 'due', '2027-02' => 'free', '2027-03' => 'free'], $months());
        $this->pay('B. Perera', '2027-01'); // the old due can still be paid, at Normal
        $this->assertSame(2000.0, (float) DB::table('receipts')->latest('id')->value('total'));
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->students['B. Perera'],
            'items' => [['enrollment_id' => $b, 'month' => '2027-02']],
        ])->assertStatus(422);

        // 5 Mar: back to paying, Half
        $this->at('2027-03-05 10:00');
        $this->putJson("/api/v1/enrollments/{$b}", ['free_card' => false, 'fee_option_id' => $this->category['fee_options'][1]['id']])
            ->assertOk()->assertJsonPath('data.fee_option_name', 'Half')->assertJsonPath('data.amount', 1000);
        $this->assertSame(['2027-01' => 'paid', '2027-02' => 'free', '2027-03' => 'due'], $months());

        // Paying needs a fee option of this class
        $this->putJson("/api/v1/enrollments/{$b}", ['free_card' => false, 'fee_option_id' => 999])->assertStatus(422);
    }

    private function pay(string $name, string $month): void
    {
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->students[$name],
            'items' => [['enrollment_id' => $this->enrolled[$name], 'month' => $month]],
        ])->assertCreated();
    }

    private function mark(string $day, string $card): void
    {
        $this->at($day.' 08:15');
        $session = $this->postJson('/api/v1/attendance/scan', ['card' => $card])->json('classes.0.session.id');
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(),
            'student_id' => DB::table('students')->where('card_number', $card)->value('id'),
            'class_session_id' => $session,
        ])->assertCreated();
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Colombo'));
    }
}
