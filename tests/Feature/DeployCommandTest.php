<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeployCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_opens_every_tutor_page_and_changes_nothing(): void
    {
        $this->withoutVite();
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman']);

        $this->artisan('nexora_tutor:deploy', ['--check' => true])
            ->expectsOutputToContain('Migrations')
            ->expectsOutputToContain('pages opened as Saman Sir Maths')
            ->expectsOutputToContain('Chrome for report PDFs')
            ->doesntExpectOutputToContain('php artisan migrate');      // --check: no deploy steps
    }

    public function test_without_tutors_it_says_what_to_do(): void
    {
        $this->artisan('nexora_tutor:deploy', ['--check' => true])
            ->expectsOutputToContain('no approved tutor yet');
    }
}
