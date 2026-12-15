<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TutorClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Views use @vite; tests do not need built assets
        $this->withoutVite();
    }

    private function teacher(bool $onboarded = true): User
    {
        $tenant = Tenant::create(['name' => $onboarded ? 'Saman Sir Maths' : null]);
        if ($onboarded) {
            $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        }

        return User::create([
            'tenant_id' => $tenant->id,
            'mobile' => '94771234567',
            'name' => $onboarded ? 'Saman' : null,
        ])->fresh();
    }

    public function test_login_with_an_sms_code(): void
    {
        $this->get('/login')->assertOk()->assertSee('Send code');

        $this->post('/login', ['mobile' => '0771234567'])->assertRedirect('/login/verify');
        $this->get('/login/verify')->assertOk()->assertSee('077 123 4567');

        $this->post('/login/verify', ['code' => $this->sms->lastCode()])->assertRedirect('/dashboard');

        $this->assertAuthenticated();
        // New teacher: name first
        $this->get('/classes')->assertRedirect('/register');
    }

    public function test_a_wrong_code_shows_an_error(): void
    {
        $this->post('/login', ['mobile' => '0771234567']);
        $wrong = $this->sms->lastCode() === '000000' ? '111111' : '000000';

        $this->post('/login/verify', ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_register_profile_then_wait_for_nexora(): void
    {
        $this->actingAs($this->teacher(onboarded: false));

        $this->put('/register', ['name' => 'Saman Perera'])->assertRedirect('/profile');
        $this->get('/classes')->assertRedirect('/profile');

        $this->put('/profile', [
            'name' => 'Saman Perera',
            'business_name' => 'Saman Sir Maths',
            'email' => 'saman@example.com',
            'town' => 'Gampaha',
            'subjects' => ['Maths', 'Science'],
            'grades' => ['10', '11'],
        ])->assertRedirect('/waiting');

        $this->get('/waiting')->assertOk()->assertSee('Thank you');
        $this->get('/classes')->assertRedirect('/waiting');
    }

    public function test_create_a_class_from_the_web_form(): void
    {
        $this->actingAs($this->teacher());
        $this->get('/classes/create')->assertOk()->assertSee('Save class');

        $response = $this->post('/classes', [
            'name' => 'Grade 11 Maths',
            'grade' => '11',
            'categories' => [
                [
                    'name' => 'Theory',
                    'fee_type' => 'monthly',
                    'start_month' => '2027-01',
                    'end_month' => '2027-03',
                    'schedules' => [
                        ['day_of_week' => '6', 'start_time' => '08:00', 'end_time' => '10:00', 'hall' => ''],
                    ],
                    'fee_options' => [
                        ['name' => 'Normal', 'amount' => '2000', 'is_default' => '1'],
                        ['name' => '50% discount', 'amount' => '1000', 'is_default' => '0'],
                    ],
                ],
            ],
        ]);

        $class = TutorClass::query()->withoutGlobalScope('tenant')->firstOrFail();
        $response->assertRedirect("/classes/{$class->id}");

        $this->get("/classes/{$class->id}")
            ->assertOk()
            ->assertSee('Grade 11 Maths')
            ->assertSee('50% discount')
            ->assertSee('13 class days');

        // Classes list: search, day filter, page
        $this->get('/classes?search=maths')->assertOk()->assertSee('Grade 11 Maths')->assertSee('1 class found');
        $this->get('/classes?search=science')->assertOk()->assertSee('No classes found');
        $this->get('/classes?day=6')->assertOk()->assertSee('Grade 11 Maths');
        $this->get('/classes?day=1')->assertOk()->assertSee('No classes found');
    }

    public function test_the_web_form_shows_errors(): void
    {
        $this->actingAs($this->teacher());

        $this->from('/classes/create')
            ->post('/classes', ['name' => ''])
            ->assertRedirect('/classes/create')
            ->assertSessionHasErrors(['name', 'categories']);
    }

    public function test_the_panel_needs_login(): void
    {
        $this->get('/classes')->assertRedirect('/login');
    }

    public function test_safe_headers_and_our_own_error_pages(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found')->assertSee('Nexora Tutor');
    }

    public function test_demo_data_is_blocked_on_the_live_server(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('nexora:demo', ['mobile' => '0711111111'])->assertFailed();
        $this->app['env'] = 'testing';
    }
}
