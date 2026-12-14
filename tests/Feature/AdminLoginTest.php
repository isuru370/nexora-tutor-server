<?php

namespace Tests\Feature;

use App\Mail\EmailCodeMail;
use App\Models\Tenant;
use App\Models\TutorNotice;
use App\Models\User;
use App\Services\Auth\LoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.nexora.super_admins' => ['0768971213'], 'services.nexora.admin_email' => 'admin@nexorait.lk']);
    }

    public function test_the_admin_number_becomes_super_admin_on_login(): void
    {
        app(LoginService::class)->loginOrRegister('94768971213');
        app(LoginService::class)->loginOrRegister('94771234567');

        $this->assertTrue(User::where('mobile', '94768971213')->first()->is_super_admin);
        $this->assertFalse((bool) User::where('mobile', '94771234567')->first()->is_super_admin);
    }

    public function test_admin_panel_needs_the_email_code_every_login(): void
    {
        Mail::fake();
        $admin = $this->admin();

        // Logged in (SMS code) but not the email code yet
        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/verify');

        $sentCode = null;
        $this->get('/admin/verify')->assertOk()->assertSee('ad***@nexorait.lk');
        Mail::assertSent(EmailCodeMail::class, function (EmailCodeMail $mail) use (&$sentCode) {
            $sentCode = $mail->code;

            return $mail->hasTo('admin@nexorait.lk');
        });

        $wrong = $sentCode === '000000' ? '111111' : '000000';
        $this->post('/admin/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        $this->get('/admin')->assertRedirect('/admin/verify');

        $this->post('/admin/verify', ['code' => $sentCode])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();

        // Logout and in again: a new email code is needed
        $this->post('/logout');
        $this->actingAs($admin)->get('/admin')->assertRedirect('/admin/verify');
    }

    public function test_teachers_cannot_open_the_admin_check(): void
    {
        $this->actingAs($this->tutor())->get('/admin/verify')->assertForbidden();
    }

    public function test_admin_sends_a_warning_and_the_tutor_closes_it(): void
    {
        $tutor = $this->tutor();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->withSession([\App\Http\Middleware\EnsureSuperAdmin::SESSION_KEY => $admin->id])
            ->get('/admin')->assertOk()->assertSee('Saman Sir Maths');

        $this->post("/admin/tutors/{$tutor->tenant_id}/notices", ['level' => 'warning', 'message' => 'Please pay the fee.', 'send_sms' => 1])
            ->assertSessionHasNoErrors();

        $notice = TutorNotice::firstOrFail();
        $this->assertTrue($notice->sms_sent);

        // App: in /me until closed (forget the admin web login first:
        // Sanctum checks the web login before the token)
        $this->app['auth']->forgetGuards();
        $token = $tutor->createToken('app')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/me')
            ->assertJsonPath('notices.0.message', 'Please pay the fee.')
            ->assertJsonPath('notices.0.level', 'warning');

        $this->withToken($token)->postJson("/api/v1/me/notices/{$notice->id}/read")
            ->assertOk()->assertJsonCount(0, 'notices');

        // Another tutor cannot close it
        // (the model in memory still has read_at null, so update the row directly)
        TutorNotice::query()->whereKey($notice->id)->update(['read_at' => null]);
        $other = User::create(['tenant_id' => Tenant::create(['name' => 'X'])->id, 'mobile' => '94775555555']);
        $this->app['auth']->forgetGuards();
        $this->withToken($other->createToken('app')->plainTextToken)->postJson("/api/v1/me/notices/{$notice->id}/read");
        $this->assertNull($notice->fresh()->read_at);

        // Web: banner, then OK
        $this->app['auth']->forgetGuards();
        $this->actingAs($tutor)->get('/classes')->assertSee('Warning from Nexora')->assertSee('Please pay the fee.');
        $this->post("/notices/{$notice->id}/read")->assertRedirect();
        $this->get('/classes')->assertDontSee('Please pay the fee.');
    }

    public function test_admin_sees_tutor_counts_and_no_teaching_pages(): void
    {
        $tutor = $this->tutor();
        $tutor->tenant->forceFill(['profile_completed_at' => now()->subDay(), 'profile_updated_at' => now()->subHours(2)])->save();

        foreach (['SSM0001' => 'A. Perera', 'SSM0002' => 'B. Silva'] as $card => $name) {
            \Illuminate\Support\Facades\DB::table('students')->insert([
                'tenant_id' => $tutor->tenant_id, 'card_number' => $card, 'initial_name' => $name,
                'gender' => 'male', 'guardian_mobile' => '94771111111', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $admin = $this->admin();
        $this->actingAs($admin)->withSession([\App\Http\Middleware\EnsureSuperAdmin::SESSION_KEY => $admin->id]);

        $this->get('/admin')->assertOk()
            ->assertViewHas('totals', fn ($t) => $t['tutors'] === 1 && $t['students'] === 2)
            ->assertSee('2 hours ago');

        $this->get("/admin/tutors/{$tutor->tenant_id}")->assertOk()
            ->assertViewHas('counts', ['classes' => 0, 'students' => 2])
            ->assertSee('Profile updated');

        // No classes / students for the admin
        $this->get('/classes')->assertRedirect('/admin');
        $this->get('/')->assertRedirect('/admin');
    }

    private function admin(): User
    {
        $tenant = Tenant::create(['name' => 'NexoraIT']);
        $user = User::create(['tenant_id' => $tenant->id, 'mobile' => '94768971213', 'name' => 'Admin']);
        $user->forceFill(['is_super_admin' => true])->save();

        return $user->fresh();
    }

    private function tutor(): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman', 'email' => 'saman@example.com'])->fresh();
    }
}
