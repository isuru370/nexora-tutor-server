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

class WebAttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_and_mark_from_the_web(): void
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        // Saturdays 08:00 - 10:00 in January 2027
        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-01',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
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

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);
        $this->travelTo(CarbonImmutable::parse('2027-01-09 07:45', 'Asia/Colombo'));

        $this->get('/attendance')->assertOk()->assertSee('Use the camera')->assertSee('No one marked yet today.');

        // USB scanner types the QR JSON
        $scan = $this->postJson('/attendance/scan', ['card' => '{"name":"nexora_tutor","qr_code":"ST001"}'])
            ->assertOk()
            ->assertJsonPath('student.initial_name', 'K. Perera')
            ->assertJsonPath('classes.0.open', true)
            ->assertJsonPath('classes.0.already_marked', false)
            ->json('classes.0');

        $this->postJson('/attendance', ['student_id' => $studentId, 'class_session_id' => $scan['session']['id']])
            ->assertOk()
            ->assertJsonPath('data.already_marked', false)
            ->assertJsonPath('data.month_count', 1)
            ->assertJsonPath('recent.0.name', 'K. Perera')
            ->assertJsonPath('recent.0.time', '7:45 AM');

        // Again: already marked
        $this->postJson('/attendance', ['student_id' => $studentId, 'class_session_id' => $scan['session']['id']])
            ->assertJsonPath('data.already_marked', true);
        $this->assertSame(1, DB::table('attendances')->count());

        // Unknown card
        $this->postJson('/attendance/scan', ['card' => 'ST999'])->assertStatus(422)->assertJsonPath('errors.card.0', 'No student has this card.');

        // The page shows today's list
        $this->get('/attendance')->assertSee('K. Perera');
    }
}
