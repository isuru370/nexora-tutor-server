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

class CloseClassDaysTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private array $theory;

    private int $studentId;

    protected function setUp(): void
    {
        parent::setUp();

        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $this->teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($this->teacher);

        // Saturdays 08:00 - 10:00 in January 2027
        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-01',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data');
        $this->theory = $class['categories'][0];

        $this->studentId = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId,
            'class_category_id' => $this->theory['id'], 'fee_option_id' => $this->theory['fee_options'][0]['id'],
        ])->assertCreated();
    }

    public function test_two_hours_after_the_class_it_completes_or_cancels(): void
    {
        // 9 Jan: K. Perera came.  16 Jan: nobody came.
        $this->at('2027-01-09 08:30');
        $this->mark('2027-01-09')->assertCreated();

        // 11:59: not yet (the class ended at 10:00)
        $this->at('2027-01-09 11:59');
        $this->artisan('sessions:close')->assertSuccessful();
        $this->assertSame('scheduled', $this->day('2027-01-09')->status);

        // 12:00: completed
        $this->at('2027-01-09 12:00');
        $this->artisan('sessions:close')->expectsOutput('Completed: 1, cancelled (no attendance): 0');
        $this->assertSame('completed', $this->day('2027-01-09')->status);

        // 16 Jan, nobody came: cancelled by itself, no SMS
        $this->at('2027-01-16 12:15');
        $this->artisan('sessions:close')->expectsOutput('Completed: 0, cancelled (no attendance): 1');
        $day = $this->day('2027-01-16');
        $this->assertSame('cancelled', $day->status);
        $this->assertSame(1, (int) $day->auto_cancelled);
        $this->assertSame('No attendance', $day->note);
        $this->assertCount(0, $this->sms->sent);

        // Later days not touched
        $this->assertSame('scheduled', $this->day('2027-01-23')->status);

        // The phone was offline and sends the 16 Jan mark now: completed
        $this->mark('2027-01-16', CarbonImmutable::parse('2027-01-16 08:10', 'Asia/Colombo'))->assertCreated();
        $this->assertSame('completed', $this->day('2027-01-16')->status);

        // Closed days cannot be changed by hand
        $this->postJson('/api/v1/sessions/'.$this->day('2027-01-16')->id.'/cancel')->assertStatus(422);

        // The web shows it
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->teacher)->get('/schedule?week=2027-01-16')->assertSee('Completed');
    }

    public function test_a_day_cancelled_by_the_tutor_stays_cancelled(): void
    {
        $this->at('2027-01-09 07:00');
        $this->postJson('/api/v1/sessions/'.$this->day('2027-01-09')->id.'/cancel', ['reason' => 'Exams'])->assertOk();

        $this->at('2027-01-09 13:00');
        $this->artisan('sessions:close')->assertSuccessful();
        $day = $this->day('2027-01-09');
        $this->assertSame(0, (int) $day->auto_cancelled);
        $this->assertSame('Exams', $day->note);
        $this->mark('2027-01-09', CarbonImmutable::parse('2027-01-09 08:10', 'Asia/Colombo'))->assertStatus(422);
    }

    public function test_attendance_open_longer_waits(): void
    {
        DB::table('tenants')->update(['attendance_after_minutes' => 180]);
        $this->at('2027-01-09 12:30');
        $this->artisan('sessions:close')->assertSuccessful();
        $this->assertSame('scheduled', $this->day('2027-01-09')->status);   // open until 13:00

        $this->at('2027-01-09 13:00');
        $this->artisan('sessions:close')->assertSuccessful();
        $this->assertSame('cancelled', $this->day('2027-01-09')->status);
    }

    private function mark(string $date, ?CarbonImmutable $at = null)
    {
        return $this->postJson('/api/v1/attendance', array_filter([
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId,
            'class_category_id' => $this->theory['id'], 'date' => $date,
            'marked_at' => $at?->toIso8601String(), 'offline' => $at ? true : null,
        ], fn ($v) => $v !== null));
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Colombo'));
    }

    private function day(string $date): object
    {
        return DB::table('class_sessions')->whereDate('date', $date)->first();
    }
}
