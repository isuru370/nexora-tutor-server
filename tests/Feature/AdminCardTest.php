<?php

namespace Tests\Feature;

use App\Models\CardDesign;
use App\Models\IdCard;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $mobile, bool $admin = false): User
    {
        $tenant = Tenant::create(['name' => $admin ? 'NexoraIT' : 'Saman Sir Maths']);
        // Approved tutor with a finished profile
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $user = User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => 'User']);
        $user->forceFill(['is_super_admin' => $admin])->save();

        // Email code of this login already checked
        $this->withSession([\App\Http\Middleware\EnsureSuperAdmin::SESSION_KEY => $user->id]);

        return $user->fresh();
    }

    public function test_only_super_admins_open_admin(): void
    {
        $teacher = $this->user('94771234567');

        $this->actingAs($teacher)->get('/admin')->assertForbidden();
        $this->actingAs($this->user('94770000000', admin: true))->get('/admin')->assertOk()->assertSee('Saman Sir Maths');
    }

    public function test_prefix_generate_download_and_print(): void
    {
        $tutor = $this->user('94771234567')->tenant;
        $this->actingAs($this->user('94770000000', admin: true));

        // Cards need a prefix first
        $this->post("/admin/tutors/{$tutor->id}/cards", ['count' => 5])->assertSessionHasErrors('count');

        $this->put("/admin/tutors/{$tutor->id}/prefix", ['prefix' => 'ssm'])->assertSessionHasNoErrors();
        $this->assertSame('SSM', $tutor->fresh()->card_prefix);

        $this->post("/admin/tutors/{$tutor->id}/cards", ['count' => 30])->assertSessionHasNoErrors();
        $this->post("/admin/tutors/{$tutor->id}/cards", ['count' => 5])->assertSessionHasNoErrors();

        $numbers = IdCard::query()->withoutGlobalScope('tenant')->orderBy('sequence')->pluck('number');
        $this->assertCount(35, $numbers);
        $this->assertSame('SSM0001', $numbers->first());
        $this->assertSame('SSM0035', $numbers->last());

        // The prefix cannot change now
        $this->put("/admin/tutors/{$tutor->id}/prefix", ['prefix' => 'ABC'])->assertSessionHasErrors('prefix');

        // Download 25: the first 25 not printed
        $first = $this->getJson("/admin/tutors/{$tutor->id}/cards/download?count=25")
            ->assertOk()
            ->assertJsonCount(25, 'numbers')
            ->assertJsonPath('numbers.0', 'SSM0001')
            ->assertJsonPath('design.layout.qr.size', fn ($size) => (float) $size === 26.0)
            ->json('numbers');

        $this->postJson("/admin/tutors/{$tutor->id}/cards/printed", ['numbers' => $first])
            ->assertOk()
            ->assertJsonPath('stats.printed', 25)
            ->assertJsonPath('stats.not_printed', 10);

        // Next download continues
        $this->getJson("/admin/tutors/{$tutor->id}/cards/download?count=25")
            ->assertJsonCount(10, 'numbers')
            ->assertJsonPath('numbers.0', 'SSM0026');

        // Print again from 3
        $this->getJson("/admin/tutors/{$tutor->id}/cards/download?count=2&from=3")
            ->assertJsonPath('numbers', ['SSM0003', 'SSM0004']);

        $this->get("/admin/tutors/{$tutor->id}")->assertOk()->assertSee('SSM0035');
    }

    public function test_two_tutors_cannot_share_a_prefix(): void
    {
        $a = $this->user('94771111111')->tenant;
        $b = $this->user('94772222222')->tenant;
        $this->actingAs($this->user('94770000000', admin: true));

        $this->put("/admin/tutors/{$a->id}/prefix", ['prefix' => 'SSM'])->assertSessionHasNoErrors();
        $this->put("/admin/tutors/{$b->id}/prefix", ['prefix' => 'SSM'])->assertSessionHasErrors('prefix');
    }

    public function test_design_background_and_layout_are_saved_in_the_database(): void
    {
        $tutor = $this->user('94771234567')->tenant;
        $this->actingAs($this->user('94770000000', admin: true));

        $this->post("/admin/tutors/{$tutor->id}/design", [
            'background' => UploadedFile::fake()->image('card.png', 1011, 638),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson("/admin/tutors/{$tutor->id}/design", [
            'layout' => ['qr' => ['x' => 5, 'y' => 6, 'size' => 30], 'number' => ['bold' => false, 'color' => '#FF0000']],
        ])->assertOk()
            ->assertJsonPath('design.layout.qr.x', 5)
            ->assertJsonPath('design.layout.number.bold', false)
            // Not sent: kept from the defaults
            ->assertJsonPath('design.layout.number.align', 'center');

        $design = CardDesign::query()->where('tenant_id', $tutor->id)->firstOrFail();
        $this->assertSame('image/png', $design->background_mime);
        $this->assertStringStartsWith('data:image/png;base64,', $design->backgroundDataUrl());
    }
}
