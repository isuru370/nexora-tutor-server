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

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_today_classes_with_who_is_present(): void
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman Perera'])->fresh();
        Sanctum::actingAs($teacher);

        // Saturdays 08:00 - 10:00 in January 2027
        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-01',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00', 'hall' => 'Hall A']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data');
        $theory = $class['categories'][0];

        $studentId = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId,
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertCreated();

        $this->travelTo(CarbonImmutable::parse('2027-01-09 08:30', 'Asia/Colombo'));
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId,
            'class_category_id' => $theory['id'], 'date' => '2027-01-09',
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher)->get('/dashboard')->assertOk()
            ->assertSee('Saman')
            ->assertSee('Grade 11 Maths')
            ->assertSee('Hall A')
            ->assertSee('8:00 AM')
            ->assertSeeText('1/1 present')
            ->assertSee('Now')
            ->assertSee('ID cards')
            ->assertSee('Income today')->assertSee('Profit')->assertSee('Present, not paid')
            ->assertSee('Last 6 months')->assertSee('Latest receipts');

        // The same for the app (JSON)
        Sanctum::actingAs($teacher);
        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.stats.classes', 1)
            ->assertJsonPath('data.stats.students', 1)
            ->assertJsonPath('data.today.0.class_name', 'Grade 11 Maths')
            ->assertJsonPath('data.today.0.present', 1)
            ->assertJsonPath('data.today.0.enrolled', 1)
            ->assertJsonPath('data.today.0.state', 'live')
            ->assertJsonPath('data.sms.approved', false)->assertJsonPath('data.sms.balance', 0)
            ->assertJsonPath('data.fee_due.people', 1)              // came, January not paid
            ->assertJsonPath('data.fee_due.students.0.name', 'K. Perera')
            ->assertJsonPath('data.money.month_label', 'January')
            ->assertJsonCount(6, 'data.months')
            ->assertJsonPath('data.unpaid_admissions', 0);
        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        // Home goes to the dashboard
        $this->get('/')->assertRedirect('/dashboard');

        // Next day: no classes
        $this->travelTo(CarbonImmutable::parse('2027-01-10 09:00', 'Asia/Colombo'));
        $this->get('/dashboard')->assertOk()->assertSee('No classes today');
    }
}
