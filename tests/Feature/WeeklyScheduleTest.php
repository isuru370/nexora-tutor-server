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

class WeeklyScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private int $scheduleId;

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $this->teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($this->teacher);

        // Saturdays 08:00 - 10:00, January - February 2027
        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-02',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00', 'hall' => 'Hall A']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data');
        $theory = $class['categories'][0];
        $this->scheduleId = (int) DB::table('class_schedules')->value('id');

        $studentId = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId,
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertCreated();

        // Saturday 16 Jan: marked
        $this->travelTo(CarbonImmutable::parse('2027-01-16 08:30', 'Asia/Colombo'));
        $this->postJson('/api/v1/attendance', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId,
            'class_category_id' => $theory['id'], 'date' => '2027-01-16',
        ])->assertCreated();

        // 23 Jan cancelled, 30 Jan moved by hand
        $this->postJson('/api/v1/sessions/'.$this->day('2027-01-23')->id.'/cancel', ['reason' => 'Exams'])->assertOk();
        $this->putJson('/api/v1/sessions/'.$this->day('2027-01-30')->id, [
            'date' => '2027-01-30', 'start_time' => '10:00', 'end_time' => '12:00', 'hall' => 'Hall A',
        ])->assertOk();
    }

    public function test_every_week_moves_but_marked_cancelled_and_changed_days_stay(): void
    {
        $this->putJson("/api/v1/schedules/{$this->scheduleId}/weekly", [
            'day_of_week' => 7, 'start_time' => '14:00', 'end_time' => '16:00', 'hall' => 'Hall B', 'from' => '2027-01-16',
        ])->assertOk()
            ->assertJsonPath('data.day_of_week', 7)
            ->assertJsonPath('removed', 4)   // Saturdays 6, 13, 20, 27 Feb
            ->assertJsonPath('kept', 3)      // 16 (marked), 23 (cancelled), 30 Jan (changed)
            ->assertJsonPath('added', 4);    // Sundays 7, 14, 21, 28 Feb

        // Before: not touched
        $this->assertSame('08:00', substr($this->day('2027-01-09')->start_time, 0, 5));
        // Kept
        $this->assertNotNull($this->day('2027-01-16'));
        $this->assertSame('cancelled', $this->day('2027-01-23')->status);
        $this->assertSame('10:00', substr($this->day('2027-01-30')->start_time, 0, 5));
        // A week that kept its day gets no Sunday
        $this->assertNull($this->day('2027-01-17'));
        $this->assertNull($this->day('2027-01-31'));
        // Old Saturdays gone, new Sundays there
        $this->assertNull($this->day('2027-02-06'));
        $sunday = $this->day('2027-02-07');
        $this->assertSame('14:00', substr($sunday->start_time, 0, 5));
        $this->assertSame('Hall B', $sunday->hall);
        $this->assertSame(0, (int) $sunday->is_extra);
    }

    public function test_from_a_past_day_or_overlap_is_refused(): void
    {
        $this->putJson("/api/v1/schedules/{$this->scheduleId}/weekly", [
            'day_of_week' => 7, 'start_time' => '14:00', 'end_time' => '16:00', 'from' => '2027-01-15',
        ])->assertUnprocessable()->assertJsonValidationErrors('date');

        $this->putJson("/api/v1/schedules/{$this->scheduleId}/weekly", [
            'day_of_week' => 7, 'start_time' => '16:00', 'end_time' => '14:00', 'from' => '2027-01-16',
        ])->assertJsonValidationErrors('end_time');
    }

    public function test_web_class_page_changes_every_week(): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->teacher);
        $classId = (int) DB::table('tutor_classes')->value('id');

        $this->get("/classes/{$classId}")->assertOk()->assertSee('Saturday')->assertSee('Change the weekly time');

        $this->from("/classes/{$classId}")->put("/schedule/weekly/{$this->scheduleId}", [
            'day_of_week' => 7, 'start_time' => '14:00', 'end_time' => '16:00', 'from' => '2027-01-16',
        ])->assertRedirect("/classes/{$classId}")
            ->assertSessionHas('status', 'Weekly time changed: 4 class days from 16 Jan. 3 marked / cancelled / changed days kept as they were.');

        $this->get("/classes/{$classId}")->assertSee('Sunday');

        // Error: back to the popup
        $this->from("/classes/{$classId}")->put("/schedule/weekly/{$this->scheduleId}", [
            'day_of_week' => 7, 'start_time' => '16:00', 'end_time' => '14:00', 'from' => '2027-01-16',
        ])->assertSessionHasErrors('end_time')->assertSessionHas('_form', "weekly-{$this->scheduleId}");
    }

    private function day(string $date): ?object
    {
        return DB::table('class_sessions')->whereDate('date', $date)->first();
    }
}
