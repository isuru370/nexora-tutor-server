<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InactiveStudentsTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private array $theory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->at('2027-01-01 09:00');

        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $this->teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($this->teacher);

        // Every Saturday, January to June
        $this->theory = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-06',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data.categories.0');
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Colombo'));
    }

    private function student(string $card): int
    {
        $id = DB::table('students')->insertGetId([
            'tenant_id' => $this->teacher->tenant_id, 'client_uuid' => (string) Str::uuid(), 'card_number' => $card,
            'initial_name' => 'Student '.$card, 'gender' => 'male', 'guardian_mobile' => '94771111111', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $id,
            'class_category_id' => $this->theory['id'], 'fee_option_id' => $this->theory['fee_options'][0]['id'],
        ])->assertCreated();

        return $id;
    }

    private function came(int $student, string $date): void
    {
        $this->at($date.' 08:30');
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student, 'class_category_id' => $this->theory['id'], 'date' => $date,
        ])->assertCreated();
    }

    public function test_60_days_away_becomes_inactive_not_deleted_and_comes_back_by_scanning(): void
    {
        $away = $this->student('ST001');
        $comes = $this->student('ST002');
        $this->came($away, '2027-01-02');
        $this->came($comes, '2027-01-02');
        $this->came($comes, '2027-02-20');

        // 1 March: 58 days since 2 Jan -> nobody yet
        $this->at('2027-03-01 02:30');
        $this->artisan('students:inactive')->assertSuccessful();
        $this->assertTrue(Student::query()->withoutGlobalScope('tenant')->find($away)->is_active);

        // 5 March: more than 60 days, class days were held -> ST001 inactive, ST002 stays
        $this->at('2027-03-05 02:30');
        $this->artisan('students:inactive')->expectsOutputToContain('Made inactive: 1')->assertSuccessful();
        $s = Student::query()->withoutGlobalScope('tenant')->find($away);
        $this->assertFalse($s->is_active);
        $this->assertSame('no_attendance', $s->inactive_reason);
        $this->assertTrue(Student::query()->withoutGlobalScope('tenant')->find($comes)->is_active);

        // The app sees it; not in fee dues
        $this->getJson("/api/v1/students/{$away}")->assertJsonPath('data.is_active', false)->assertJsonPath('data.inactive_reason', 'no_attendance');

        // Came back on Saturday 6 March and scanned the card: active again, marked
        $this->at('2027-03-06 08:30');
        $this->postJson('/api/v1/attendance/scan', ['card' => 'ST001'])->assertOk()->assertJsonPath('reactivated', true);
        $this->assertTrue(Student::query()->withoutGlobalScope('tenant')->find($away)->is_active);
    }

    public function test_new_students_and_the_setting_off_are_left_alone(): void
    {
        $this->student('ST001');                          // joined 1 Jan, never came

        // Setting off: nothing happens
        $this->putJson('/api/v1/me/settings', ['auto_inactive' => false])->assertOk()->assertJsonPath('tenant.settings.auto_inactive', false);
        $this->at('2027-04-01 02:30');
        $this->artisan('students:inactive')->expectsOutputToContain('Made inactive: 0');

        // Setting on: inactive
        $this->putJson('/api/v1/me/settings', ['auto_inactive' => true])->assertOk();
        $this->artisan('students:inactive')->expectsOutputToContain('Made inactive: 1');

        // Joined 20 days ago: too new
        $this->at('2027-03-12 09:00');
        $new = $this->student('ST009');
        $this->at('2027-04-01 02:30');
        $this->artisan('students:inactive');
        $this->assertTrue(Student::query()->withoutGlobalScope('tenant')->find($new)->is_active);
    }

    public function test_tutor_switches_a_student_off_and_on(): void
    {
        $id = $this->student('ST001');

        $this->postJson("/api/v1/students/{$id}/active", ['active' => false])->assertOk()
            ->assertJsonPath('data.is_active', false)->assertJsonPath('data.inactive_reason', 'manual');
        $this->postJson("/api/v1/students/{$id}/active", ['active' => true])->assertOk()
            ->assertJsonPath('data.is_active', true)->assertJsonPath('data.inactive_at', null);

        // Web: list filter, page button
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->teacher);
        $this->post("/students/{$id}/active", ['active' => 0])->assertSessionHas('status');
        $this->get('/students?status=inactive')->assertOk()->assertSee('Student ST001')->assertSee('Inactive');
        $this->get('/students?status=active')->assertOk()->assertDontSee('Student ST001');
        $this->get("/students/{$id}")->assertOk()->assertSee('Make active');
        $this->get('/dashboard')->assertOk()->assertSee('1 inactive student');
        $this->get('/settings')->assertOk()->assertSee('Inactive after 60 days');
    }
}
