<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_week_change_cancel_restore_and_extra_day(): void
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
        $categoryId = $class['categories'][0]['id'];
        $day = fn (string $date) => DB::table('class_sessions')->whereDate('date', $date)->first();

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);
        $this->travelTo(CarbonImmutable::parse('2027-01-11 09:00', 'Asia/Colombo')); // Monday

        // This week: Saturday 16th
        $this->get('/schedule')->assertOk()
            ->assertSee('Grade 11 Maths')
            ->assertSee('8:00 AM')
            ->assertSee('Extra class day');

        // Change the time and hall
        $id = $day('2027-01-16')->id;
        $this->from('/schedule')->put("/schedule/{$id}", [
            'date' => '2027-01-16', 'start_time' => '09:00', 'end_time' => '11:00', 'hall' => 'Hall B',
        ])->assertRedirect('/schedule?week=2027-01-16')->assertSessionHas('status', 'Class day changed.');
        $this->assertSame('Hall B', $day('2027-01-16')->hall);

        // Ends before it starts: back to the popup with the error
        $this->from('/schedule')->put("/schedule/{$id}", [
            'date' => '2027-01-16', 'start_time' => '11:00', 'end_time' => '09:00',
        ])->assertRedirect('/schedule')->assertSessionHasErrors('end_time')->assertSessionHas('_form', "edit-{$id}");

        // Cancel, then put back on
        $this->from('/schedule')->post("/schedule/{$id}/cancel", ['reason' => 'Exam week'])->assertRedirect();
        $this->assertSame('cancelled', $day('2027-01-16')->status);
        $this->get('/schedule')->assertSee('Cancelled')->assertSee('Exam week')->assertSee('Put back on');
        $this->from('/schedule')->post("/schedule/{$id}/restore")->assertRedirect();
        $this->assertSame('scheduled', $day('2027-01-16')->status);

        // Extra day on Wednesday
        $this->from('/schedule')->post('/schedule', [
            'class_category_id' => $categoryId, 'date' => '2027-01-13', 'start_time' => '15:00', 'end_time' => '17:00',
        ])->assertRedirect('/schedule?week=2027-01-13');
        $this->assertTrue((bool) $day('2027-01-13')->is_extra);
        $this->get('/schedule?week=2027-01-13')->assertSee('Extra')->assertSee('3:00 PM');

        // Last Saturday cannot change
        $past = $day('2027-01-09')->id;
        $this->from('/schedule')->post("/schedule/{$past}/cancel")->assertSessionHasErrors('date');
        $this->assertSame('scheduled', $day('2027-01-09')->status);

        // Another week
        $this->get('/schedule?week=2027-01-09')->assertOk()->assertDontSee('Put back on');
    }
}
