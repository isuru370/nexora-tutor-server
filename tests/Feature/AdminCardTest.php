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

    public function test_prefix_then_download_cards_once(): void
    {
        $tutor = $this->user('94771234567')->tenant;
        $this->actingAs($this->user('94770000000', admin: true));

        // Cards need a prefix first
        $this->postJson("/admin/tutors/{$tutor->id}/cards/download", ['count' => 5])->assertJsonValidationErrors('count');

        $this->put("/admin/tutors/{$tutor->id}/prefix", ['prefix' => 'st'])->assertSessionHasNoErrors();
        $this->assertSame('ST', $tutor->fresh()->card_prefix);

        // Download 9: ST001 ... ST009, with the design
        $this->postJson("/admin/tutors/{$tutor->id}/cards/download", ['count' => 9])
            ->assertOk()
            ->assertJsonCount(9, 'numbers')
            ->assertJsonPath('numbers.0', 'ST001')
            ->assertJsonPath('numbers.8', 'ST009')
            ->assertJsonPath('design.layout.qr.size', fn ($size) => (float) $size === 26.0)
            ->assertJsonPath('stats.free', 9);

        // The tutor is told (app + web message, no SMS)
        $notice = \App\Models\TutorNotice::query()->where('tenant_id', $tutor->id)->firstOrFail();
        $this->assertStringContainsString('ST001 – ST009', $notice->message);
        $this->assertSame('info', $notice->level);
        $this->assertFalse($notice->sms_sent);

        // The next download starts after them: never the same card twice
        $second = $this->postJson("/admin/tutors/{$tutor->id}/cards/download", ['count' => 991])
            ->assertOk()
            ->json('numbers');
        $this->assertSame('ST010', $second[0]);
        $this->assertSame('ST100', $second[90]);
        $this->assertSame('ST999', $second[989]);
        $this->assertSame('ST1000', $second[990]);

        $this->assertSame(1000, IdCard::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(1000, IdCard::query()->withoutGlobalScope('tenant')->distinct()->count('number'));

        // The prefix cannot change now, and the old GET download is gone
        $this->put("/admin/tutors/{$tutor->id}/prefix", ['prefix' => 'ABC'])->assertSessionHasErrors('prefix');
        $this->getJson("/admin/tutors/{$tutor->id}/cards/download?count=5")->assertStatus(405);

        $this->get("/admin/tutors/{$tutor->id}")->assertOk()->assertSee('ST1001');
    }

    public function test_the_tutor_sees_the_card_stock_and_who_to_call(): void
    {
        $teacher = $this->user('94771234567');
        $tutor = $teacher->tenant;
        $this->actingAs($this->user('94770000000', admin: true));
        $this->put("/admin/tutors/{$tutor->id}/prefix", ['prefix' => 'ST']);
        $this->postJson("/admin/tutors/{$tutor->id}/cards/download", ['count' => 14]);

        // ST001 given to a student; ST002 was given and then replaced (lost)
        foreach (['ST001' => null, 'ST002' => now()] as $number => $disabled) {
            $studentId = \Illuminate\Support\Facades\DB::table('students')->insertGetId([
                'tenant_id' => $tutor->id, 'card_number' => $number, 'initial_name' => 'K. Perera',
                'gender' => 'male', 'guardian_mobile' => '94771111111', 'created_at' => now(), 'updated_at' => now(),
            ]);
            IdCard::query()->withoutGlobalScope('tenant')->where('number', $number)
                ->update(['student_id' => $studentId, 'disabled_at' => $disabled]);
        }

        $this->app['auth']->forgetGuards();
        $this->withToken($teacher->createToken('app')->plainTextToken)->getJson('/api/v1/me')
            ->assertJsonPath('tenant.card_stock.issued', 14)
            ->assertJsonPath('tenant.card_stock.given', 1)
            ->assertJsonPath('tenant.card_stock.replaced', 1)
            ->assertJsonPath('tenant.card_stock.free', 12)
            ->assertJsonPath('tenant.card_stock.low', true)
            ->assertJsonPath('tenant.card_stock.contact', '0768971213');

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher)->get('/students')->assertOk()
            ->assertSee('12')
            ->assertSee('0768971213');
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
