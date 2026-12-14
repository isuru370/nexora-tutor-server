<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_time_sms_and_print_settings(): void
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        $this->actingAs($teacher);

        $this->get('/settings')->assertOk()
            ->assertSee('Attendance time')
            ->assertSee('3:00 PM')          // 4 PM class opens 60 minutes before
            ->assertSee('Voice')
            ->assertSee('Locked: you need an approved SMS Sender ID.')
            ->assertSee('Print receipts');

        // Attendance time
        $this->put('/settings', ['attendance_before_minutes' => 30, 'attendance_after_minutes' => 15])
            ->assertRedirect('/settings')->assertSessionHas('status', 'Settings saved.');
        $this->assertSame(30, (int) $tenant->fresh()->attendance_before_minutes);
        $this->get('/settings')->assertSee('3:30 PM')->assertSee('6:15 PM');
        $this->put('/settings', ['attendance_before_minutes' => 900])->assertSessionHasErrors('attendance_before_minutes');

        $this->put('/settings', ['attendance_no_time_limit' => 1]);
        $this->assertTrue((bool) $tenant->fresh()->attendance_no_time_limit);
        $this->get('/settings')->assertDontSee('Open before the class');

        // SMS needs an approved sender ID
        $this->from('/settings')->put('/settings', ['sms_attendance' => 1])->assertSessionHasErrors('sms_attendance');
        $tenant->forceFill(['sms_sender_name' => 'SamanMaths', 'sms_sender_status' => 'approved'])->save();
        $this->put('/settings', ['sms_attendance' => 1])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $tenant->fresh()->sms_attendance);
        $this->get('/settings')->assertSee('Sent in your name: SamanMaths');

        // Print
        $this->put('/settings', ['print_receipts' => 1]);
        $this->assertTrue((bool) $tenant->fresh()->print_receipts);
    }
}
