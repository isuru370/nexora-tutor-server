<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_edit_cancel_restore_and_extra_day(): void
    {
        Sanctum::actingAs($this->teacher());
        $class = $this->makeClass();

        // Saturdays in January 2027: 2, 9, 16, 23, 30
        $days = $this->getJson('/api/v1/sessions?from=2027-01-01&to=2027-01-31')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.date', '2027-01-02')
            ->assertJsonPath('data.0.class_name', 'Grade 11 Maths')
            ->assertJsonPath('data.0.category_name', 'Theory')
            ->assertJsonPath('data.0.start_time', '08:00')
            ->assertJsonPath('data.0.editable', true)
            ->json('data');

        // Move 9 Jan to Sunday 10 Jan, 9-11, Hall B
        $this->putJson("/api/v1/sessions/{$days[1]['id']}", [
            'date' => '2027-01-10', 'start_time' => '09:00', 'end_time' => '11:00', 'hall' => 'Hall B',
        ])->assertOk()
            ->assertJsonPath('data.date', '2027-01-10')
            ->assertJsonPath('data.hall', 'Hall B');

        // Onto a day the class already has: no
        $this->putJson("/api/v1/sessions/{$days[1]['id']}", [
            'date' => '2027-01-16', 'start_time' => '09:00', 'end_time' => '11:00',
        ])->assertStatus(422)->assertJsonValidationErrors('date');

        // End before start: no
        $this->putJson("/api/v1/sessions/{$days[2]['id']}", [
            'date' => '2027-01-16', 'start_time' => '11:00', 'end_time' => '09:00',
        ])->assertStatus(422)->assertJsonValidationErrors('end_time');

        // Cancel, then undo
        $this->postJson("/api/v1/sessions/{$days[2]['id']}/cancel", ['reason' => 'Poya day'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.note', 'Poya day');
        $this->postJson("/api/v1/sessions/{$days[2]['id']}/restore")
            ->assertOk()->assertJsonPath('data.status', 'scheduled');

        // An extra day
        $this->postJson('/api/v1/sessions', [
            'class_category_id' => $class['categories'][0]['id'],
            'date' => '2027-01-20', 'start_time' => '15:00', 'end_time' => '17:00', 'note' => 'Extra paper class',
        ])->assertCreated()->assertJsonPath('data.is_extra', true);

        $this->getJson('/api/v1/sessions?from=2027-01-01&to=2027-01-31')->assertJsonCount(6, 'data');
    }

    public function test_days_before_today_cannot_change(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $class = $this->makeClass();
        $category = $class['categories'][0];
        $yesterday = now(config('services.nexora.timezone'))->subDay()->toDateString();

        $id = DB::table('class_sessions')->insertGetId([
            'tenant_id' => $teacher->tenant_id, 'tutor_class_id' => $class['id'], 'class_category_id' => $category['id'],
            'class_schedule_id' => null, 'date' => $yesterday, 'start_time' => '08:00', 'end_time' => '10:00',
            'status' => 'scheduled', 'is_extra' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->getJson("/api/v1/sessions?from={$yesterday}&to={$yesterday}")->assertJsonPath('data.0.editable', false);
        $this->postJson("/api/v1/sessions/{$id}/cancel")->assertStatus(422)->assertJsonValidationErrors('date');
        $this->putJson("/api/v1/sessions/{$id}", ['date' => '2027-02-01', 'start_time' => '08:00', 'end_time' => '10:00'])
            ->assertStatus(422);

        // A new day before today: no. Today: yes.
        $this->postJson('/api/v1/sessions', [
            'class_category_id' => $category['id'], 'date' => $yesterday, 'start_time' => '08:00', 'end_time' => '10:00',
        ])->assertStatus(422)->assertJsonValidationErrors('date');
        $this->postJson('/api/v1/sessions', [
            'class_category_id' => $category['id'], 'date' => ClassSession::today(), 'start_time' => '08:00', 'end_time' => '10:00',
        ])->assertCreated()->assertJsonPath('data.editable', true);
    }

    private function makeClass(): array
    {
        return $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths',
            'grade' => '11',
            'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-01',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data');
    }

    private function teacher(): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
    }
}
