<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AppLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_opens_a_web_report_once_without_the_sidebar(): void
    {
        $tenant = Tenant::create(['name' => 'Success Academy']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        // Only report pages
        $this->postJson('/api/v1/web-link', ['to' => '/settings'])->assertStatus(422);
        $this->postJson('/api/v1/web-link', ['to' => '//evil.com/reports'])->assertStatus(422);

        $path = $this->postJson('/api/v1/web-link', ['to' => '/reports/income?month=2026-12'])->assertOk()->json('path');
        $this->assertStringStartsWith('/app/open?', $path);

        $this->app['auth']->forgetGuards();
        $this->get($path)->assertRedirect('/reports/income?month=2026-12');
        $this->assertAuthenticatedAs($teacher, 'web');

        // Inside the app: no sidebar, no Excel / PDF buttons
        $this->get('/reports/income?month=2026-12')->assertOk()
            ->assertSee('Monthly income')
            ->assertDontSee('Replace card')        // sidebar item
            ->assertDontSee('Download Excel');

        // Once only, and a changed link is refused
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($path)->assertForbidden();
        $this->get(str_replace('month%3D2026-12', 'month%3D2026-11', $path))->assertForbidden();
    }

    public function test_a_link_needs_the_app_login(): void
    {
        $this->postJson('/api/v1/web-link', ['to' => '/reports'])->assertUnauthorized();
    }
}
