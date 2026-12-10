<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OtpLoginTest extends TestCase
{
    use RefreshDatabase;

    private function requestCode(string $mobile = '0771234567')
    {
        return $this->postJson('/api/v1/auth/otp/request', ['mobile' => $mobile]);
    }

    private function verify(string $code, string $mobile = '0771234567')
    {
        return $this->postJson('/api/v1/auth/otp/verify', [
            'mobile' => $mobile,
            'code' => $code,
            'device_name' => 'test phone',
        ]);
    }

    public function test_it_sends_a_code_and_stores_it_hashed(): void
    {
        $this->requestCode()
            ->assertOk()
            ->assertJson(['mobile' => '94771234567', 'expires_in' => 300]);

        $this->assertCount(1, $this->sms->sent);
        $this->assertSame(['94771234567'], $this->sms->sent[0]['to']);

        $code = $this->sms->lastCode();
        $this->assertNotNull($code);
        $this->assertDatabaseMissing('otp_codes', ['code_hash' => $code]);
    }

    public function test_it_rejects_an_invalid_number(): void
    {
        $this->requestCode('12345')->assertStatus(422)->assertJsonValidationErrors('mobile');
        $this->assertCount(0, $this->sms->sent);
    }

    public function test_a_new_number_gets_a_new_teacher_account(): void
    {
        $this->requestCode();

        $this->verify($this->sms->lastCode())
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'mobile'], 'tenant' => ['id', 'plan']])
            ->assertJson(['is_new' => true, 'needs_onboarding' => true, 'tenant' => ['plan' => 'trial']]);

        $this->assertSame(1, Tenant::count());
        $user = User::firstOrFail();
        $this->assertSame('94771234567', $user->mobile);
        $this->assertSame(User::ROLE_OWNER, $user->role);
        $this->assertNotNull($user->mobile_verified_at);
    }

    public function test_an_existing_teacher_logs_in_to_the_same_account(): void
    {
        $this->requestCode();
        $first = $this->verify($this->sms->lastCode())->json();

        $this->requestCode();
        $second = $this->verify($this->sms->lastCode())->assertOk()->json();

        $this->assertFalse($second['is_new']);
        $this->assertSame($first['tenant']['id'], $second['tenant']['id']);
        $this->assertSame(1, Tenant::count());
    }

    public function test_a_wrong_code_counts_tries_and_then_blocks(): void
    {
        $this->requestCode();
        $right = $this->sms->lastCode();
        $wrong = $right === '000000' ? '111111' : '000000';

        $this->verify($wrong)->assertStatus(422)->assertJson(['attempts_left' => 4]);

        for ($i = 0; $i < 4; $i++) {
            $this->verify($wrong);
        }

        // Even the right code is refused after 5 wrong tries
        $this->verify($right)->assertStatus(429);
        $this->assertSame(0, User::count());
    }

    public function test_an_expired_code_is_refused(): void
    {
        $this->requestCode();
        $code = $this->sms->lastCode();

        $this->travel(6)->minutes();

        $this->verify($code)->assertStatus(422);
    }

    public function test_a_code_works_only_once(): void
    {
        $this->requestCode();
        $code = $this->sms->lastCode();

        $this->verify($code)->assertOk();
        $this->verify($code)->assertStatus(422);
    }

    public function test_a_new_code_cancels_the_old_one(): void
    {
        $this->requestCode();
        $old = $this->sms->lastCode();
        $this->requestCode();
        $new = $this->sms->lastCode();

        if ($old !== $new) {
            $this->verify($old)->assertStatus(422);
        }
        $this->verify($new)->assertOk();
    }

    public function test_a_number_can_ask_for_only_three_codes_in_ten_minutes(): void
    {
        $this->requestCode()->assertOk();
        $this->requestCode()->assertOk();
        $this->requestCode()->assertOk();
        $this->requestCode()->assertStatus(429)->assertJsonStructure(['retry_after']);

        $this->travel(11)->minutes();
        $this->requestCode()->assertOk();
    }

    public function test_no_code_is_kept_when_the_sms_fails(): void
    {
        $this->sms->fail = true;

        $this->requestCode()->assertStatus(503);
        $this->assertSame(0, OtpCode::count());
    }

    public function test_onboarding_sets_the_teacher_and_business_name(): void
    {
        $this->requestCode();
        $token = $this->verify($this->sms->lastCode())->json('token');

        $this->withToken($token)->putJson('/api/v1/me', [
            'name' => 'Saman Perera',
            'business_name' => 'Saman Sir Maths',
            'subject' => 'Mathematics',
        ])->assertOk()->assertJson([
            'needs_onboarding' => false,
            'user' => ['name' => 'Saman Perera'],
            'tenant' => ['name' => 'Saman Sir Maths', 'subject' => 'Mathematics'],
        ]);

        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJson(['needs_onboarding' => false]);
    }

    public function test_me_needs_a_token(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->requestCode();
        $token = $this->verify($this->sms->lastCode())->json('token');

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_a_disabled_teacher_cannot_log_in(): void
    {
        $this->requestCode();
        $this->verify($this->sms->lastCode());
        Tenant::query()->update(['is_active' => false]);

        $this->requestCode();
        $this->verify($this->sms->lastCode())->assertForbidden();
    }
}
