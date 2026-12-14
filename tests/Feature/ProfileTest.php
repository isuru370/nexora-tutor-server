<?php

namespace Tests\Feature;

use App\Mail\EmailCodeMail;
use App\Models\Grade;
use App\Models\Image;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    /** Logs in a new number with the SMS code and returns the token */
    private function newTutor(string $mobile = '0771234567'): string
    {
        $this->postJson('/api/v1/auth/otp/request', ['mobile' => $mobile]);

        return $this->postJson('/api/v1/auth/otp/verify', ['mobile' => $mobile, 'code' => $this->sms->lastCode()])
            ->assertOk()
            ->json('token');
    }

    private function profile(array $override = []): array
    {
        return array_merge([
            'name' => 'Saman Perera',
            'business_name' => 'Saman Sir Maths',
            'email' => 'Saman@Example.com',
            'whatsapp' => '0712223334',
            'address' => '12, Main Street',
            'town' => 'Gampaha',
            'subjects' => ['Maths', 'Science'],
            'grades' => ['10', '11'],
        ], $override);
    }

    private function png(): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD is not installed');
        }
        $image = imagecreatetruecolor(1200, 800);
        ob_start();
        imagepng($image);

        return base64_encode((string) ob_get_clean());
    }

    public function test_sign_up_register_profile_then_nexora_approves(): void
    {
        $token = $this->newTutor();

        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('stage', 'register');
        $this->withToken($token)->getJson('/api/v1/classes')->assertForbidden()->assertJsonPath('stage', 'register');

        // 1. Name
        $this->withToken($token)->postJson('/api/v1/me/register', ['name' => 'Saman Perera'])
            ->assertOk()
            ->assertJsonPath('stage', 'profile');

        // 2. Profile
        $this->withToken($token)->putJson('/api/v1/me', $this->profile())
            ->assertOk()
            ->assertJsonPath('stage', 'pending')
            ->assertJsonPath('user.email', 'saman@example.com')
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('user.whatsapp', '94712223334')
            ->assertJsonPath('tenant.name', 'Saman Sir Maths')
            ->assertJsonPath('tenant.subjects', ['Maths', 'Science'])
            ->assertJsonPath('tenant.grades', ['10', '11'])
            ->assertJsonPath('tenant.town', 'Gampaha');

        // Subjects and grades are ready for classes and students
        $this->assertSame(2, Subject::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(2, Grade::query()->withoutGlobalScope('tenant')->count());

        // 3. Waiting for Nexora
        $this->withToken($token)->getJson('/api/v1/classes')->assertForbidden()->assertJsonPath('stage', 'pending');

        // 4. Super admin approves on the web
        $tenant = Tenant::query()->firstOrFail();
        $admin = $this->superAdmin();
        $this->actingAs($admin)->post("/admin/tutors/{$tenant->id}/status", ['status' => 'approved'])->assertRedirect();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('stage', 'ready');
        $this->withToken($token)->getJson('/api/v1/classes')->assertOk();
    }

    public function test_profile_needs_the_main_fields(): void
    {
        $token = $this->newTutor();
        $this->withToken($token)->postJson('/api/v1/me/register', ['name' => 'Saman']);

        $this->withToken($token)->putJson('/api/v1/me', ['name' => 'Saman'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['business_name', 'email', 'subjects']);

        $this->withToken($token)->putJson('/api/v1/me', $this->profile(['email' => 'not-an-email', 'whatsapp' => '123']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'whatsapp']);
    }

    public function test_email_is_verified_with_a_code_and_a_new_email_needs_it_again(): void
    {
        Mail::fake();
        $token = $this->newTutor();
        $this->withToken($token)->postJson('/api/v1/me/register', ['name' => 'Saman']);
        $this->withToken($token)->putJson('/api/v1/me', $this->profile());

        $this->withToken($token)->postJson('/api/v1/me/email/send-code')->assertOk();

        $code = null;
        Mail::assertSent(EmailCodeMail::class, function (EmailCodeMail $mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('saman@example.com');
        });

        $wrong = $code === '000000' ? '111111' : '000000';
        $this->withToken($token)->postJson('/api/v1/me/email/verify', ['code' => $wrong])->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/me/email/verify', ['code' => $code])
            ->assertOk()
            ->assertJsonPath('user.email_verified', true);

        // Same email again: still verified. New email: not verified.
        $this->withToken($token)->putJson('/api/v1/me', $this->profile())->assertJsonPath('user.email_verified', true);
        $this->withToken($token)->putJson('/api/v1/me', $this->profile(['email' => 'new@example.com']))
            ->assertJsonPath('user.email_verified', false);
    }

    public function test_photo_and_logo_are_kept_in_the_database(): void
    {
        $token = $this->newTutor();
        $this->withToken($token)->postJson('/api/v1/me/register', ['name' => 'Saman']);

        $this->withToken($token)->postJson('/api/v1/me/photo', ['photo' => $this->png()])
            ->assertOk()
            ->assertJsonPath('user.photo_url', fn ($url) => str_contains((string) $url, '/api/v1/me/photo?v='));

        $this->withToken($token)->postJson('/api/v1/me/logo', ['logo' => $this->png()])
            ->assertOk()
            ->assertJsonPath('tenant.logo_url', fn ($url) => str_contains((string) $url, '/api/v1/me/logo?v='));

        $photo = Image::query()->where('kind', Image::USER_PHOTO)->firstOrFail();
        $logo = Image::query()->where('kind', Image::LOGO)->firstOrFail();
        $this->assertSame('image/jpeg', $photo->mime);
        $this->assertSame('image/png', $logo->mime);

        $this->withToken($token)->get('/api/v1/me/logo')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->withToken($token)->deleteJson('/api/v1/me/photo')->assertOk()->assertJsonPath('user.photo_url', null);
    }

    public function test_sms_sender_name_request_shows_the_prices(): void
    {
        PlatformSettings::save(['sms_rate_sinhala' => '1.40']);
        $token = $this->newTutor();

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertJsonPath('sms_pricing.sender_id_fee', fn ($v) => (float) $v === 5000.0)
            ->assertJsonPath('sms_pricing.sms_rate_english', fn ($v) => (float) $v === 0.70)
            ->assertJsonPath('sms_pricing.sms_rate_sinhala', fn ($v) => (float) $v === 1.40);

        $this->withToken($token)->postJson('/api/v1/me/sms-sender', ['sender_name' => 'Saman Maths!'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sender_name');

        $this->withToken($token)->postJson('/api/v1/me/sms-sender', ['sender_name' => 'SamanMaths'])
            ->assertOk()
            ->assertJsonPath('tenant.sms_sender.name', 'SamanMaths')
            ->assertJsonPath('tenant.sms_sender.status', 'requested');

        $tenant = Tenant::query()->firstOrFail();
        $this->actingAs($this->superAdmin())->post("/admin/tutors/{$tenant->id}/sender", ['status' => 'approved']);
        $this->assertSame('approved', $tenant->fresh()->sms_sender_status);
    }

    public function test_admin_sets_the_prices_on_the_web(): void
    {
        $this->withoutVite();
        $admin = $this->superAdmin();

        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('SMS prices');
        $this->actingAs($admin)->put('/admin/settings', ['sender_id_fee' => '4500', 'sms_rate_english' => '0.75', 'sms_rate_sinhala' => '1.5'])
            ->assertSessionHasNoErrors();

        $this->assertSame(4500.0, PlatformSettings::smsPricing()['sender_id_fee']);
    }

    private function superAdmin(): User
    {
        $tenant = Tenant::create(['name' => 'NexoraIT']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $user = User::create(['tenant_id' => $tenant->id, 'mobile' => '94770000000', 'name' => 'Admin']);
        $user->forceFill(['is_super_admin' => true])->save();

        // Email code of this login already checked
        $this->withSession([\App\Http\Middleware\EnsureSuperAdmin::SESSION_KEY => $user->id]);

        return $user->fresh();
    }
}
