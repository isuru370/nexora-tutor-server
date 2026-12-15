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

    public function test_the_app_saves_the_open_report_as_excel_or_pdf(): void
    {
        $tenant = Tenant::create(['name' => 'Success Academy']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        // Excel of the page the app has open
        $this->get('/api/v1/reports/file?format=xlsx&to='.urlencode('/reports/income?month=2026-12'))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // PDF: a real PDF made on the server (when Chrome is on this computer)
        if (\App\Support\HtmlPdf::chrome()) {
            $pdf = $this->get('/api/v1/reports/file?format=pdf&to='.urlencode('/reports/summary?month=2026-12'))->assertOk()
                ->assertHeader('content-type', 'application/pdf')
                ->assertHeader('X-File-Name', 'success-academy-class-summary-december-2026.pdf');
            $this->assertStringStartsWith('%PDF-', $pdf->getContent());

            // Admissions have their own export
            $this->get('/api/v1/reports/file?format=pdf&to='.urlencode('/unpaid-admissions?month=2026-12'))->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        } else {
            config(['services.nexora.chrome_path' => '/nope/chrome']);
            $this->getJson('/api/v1/reports/file?format=pdf&to='.urlencode('/reports/summary'))->assertStatus(503);
        }
        $this->get('/api/v1/reports/file?format=xlsx&to='.urlencode('/cards/report?month=2026-12'))->assertOk();

        // Only report pages
        $this->getJson('/api/v1/reports/file?format=pdf&to='.urlencode('/settings'))->assertStatus(422);
        $this->getJson('/api/v1/reports/file?format=doc&to='.urlencode('/reports'))->assertStatus(422);
    }

    public function test_a_link_needs_the_app_login(): void
    {
        $this->postJson('/api/v1/web-link', ['to' => '/reports'])->assertUnauthorized();
    }
}
