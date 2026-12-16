<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\SmsLedger;
use App\Models\SmsTopup;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Sms\SmsCredits;
use App\Services\Sms\TutorSms;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SmsTopupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        PlatformSettings::save(['bank_name' => 'Commercial Bank', 'bank_account_number' => '8001234567']);
    }

    public function test_rs_1000_buys_1428_sms(): void
    {
        $this->assertSame(1428, SmsCredits::smsFor(1000));
        $this->assertSame(714, SmsCredits::smsFor(500));
        $this->assertSame(1, SmsCredits::smsFor(0.70));
        $this->assertSame(0, SmsCredits::smsFor(0.69));
    }

    public function test_tutor_uploads_a_receipt_and_nexora_adds_the_sms(): void
    {
        $tutor = $this->tutor();
        Sanctum::actingAs($tutor);

        // Too small / no sender ID
        $this->postJson('/api/v1/me/sms/topup', ['amount' => 100, 'receipt' => base64_encode($this->jpeg())])
            ->assertStatus(422)->assertJsonValidationErrors('amount');

        $this->postJson('/api/v1/me/sms/topup', ['amount' => 1000, 'receipt' => base64_encode($this->jpeg())])
            ->assertCreated()
            ->assertJsonPath('data.balance', 0)
            ->assertJsonPath('data.pending', true)
            ->assertJsonPath('data.topups.0.sms', 1428)
            ->assertJsonPath('data.rate', 0.7);

        // One at a time
        $this->postJson('/api/v1/me/sms/topup', ['amount' => 1000, 'receipt' => base64_encode($this->jpeg())])
            ->assertStatus(422);

        // Nexora checks it
        $topup = SmsTopup::sole();
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/sms-payments')->assertOk()
            ->assertSee('Receipt OK, add 1,428 SMS')->assertSee('Saman Sir Maths');
        $this->actingAs($admin)->get("/admin/sms-topups/{$topup->id}/receipt")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($admin)->post("/admin/sms-topups/{$topup->id}", ['decision' => 'ok'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(1428, $tutor->tenant->fresh()->sms_balance);
        $this->assertDatabaseHas('sms_ledger', ['tenant_id' => $tutor->tenant_id, 'type' => 'topup', 'sms' => 1428, 'balance' => 1428]);

        // Checked once only
        $this->actingAs($admin)->post("/admin/sms-topups/{$topup->id}", ['decision' => 'ok'])->assertSessionHasErrors('note');
        $this->assertSame(1428, $tutor->tenant->fresh()->sms_balance);

        Sanctum::actingAs($tutor->fresh());
        $this->getJson('/api/v1/me/sms')->assertOk()->assertJsonPath('data.balance', 1428)
            ->assertJsonPath('data.topups.0.status', 'approved')->assertJsonPath('data.history.0.sms', 1428);
    }

    public function test_not_clear_receipt_adds_nothing(): void
    {
        $tutor = $this->tutor();
        Sanctum::actingAs($tutor);
        $this->postJson('/api/v1/me/sms/topup', ['amount' => 700, 'receipt' => base64_encode($this->jpeg())])->assertCreated();

        $this->actingAs($this->admin())->post('/admin/sms-topups/'.SmsTopup::sole()->id, ['decision' => 'unclear', 'note' => 'Amount not clear'])
            ->assertRedirect();

        $this->assertSame(0, $tutor->tenant->fresh()->sms_balance);
        Sanctum::actingAs($tutor);
        $this->getJson('/api/v1/me/sms')->assertJsonPath('data.topups.0.note', 'Amount not clear')->assertJsonPath('data.pending', false);
    }

    public function test_each_sms_takes_one_and_with_no_balance_nothing_is_sent(): void
    {
        $tenant = $this->tutor()->tenant;
        $tenant->forceFill(['sms_balance' => 2])->save();
        $sms = app(TutorSms::class);

        $this->assertSame('sent', $sms->send($tenant, '94771111111', 'Saman Sir: Received Rs. 2000.', 'receipt', 'RCE-1'));
        $this->assertSame(1, $tenant->fresh()->sms_balance);

        // Two parents = 2 SMS: not enough, nothing sent, nothing taken
        $this->assertSame('no_balance', $sms->send($tenant, ['94771111111', '94772222222'], 'Class cancelled.', 'schedule'));
        $this->assertSame(1, $tenant->fresh()->sms_balance);
        $this->assertCount(1, $this->sms->sent);

        // A long message is 2 SMS
        $tenant->forceFill(['sms_balance' => 10])->save();
        $sms->send($tenant, '94771111111', str_repeat('a', 200), 'attendance');
        $this->assertSame(8, $tenant->fresh()->sms_balance);

        // The provider failed: given back
        $this->sms->fail = true;
        $this->assertSame('failed', $sms->send($tenant, '94771111111', 'Hi', 'attendance'));
        $this->assertSame(8, $tenant->fresh()->sms_balance);
        $this->assertSame(1, SmsLedger::query()->where('type', 'refund')->count());
    }

    public function test_tutor_page_and_profit_for_nexora(): void
    {
        PlatformSettings::save(['sms_cost' => '0.57']);
        $tutor = $this->tutor();
        $tutor->tenant->forceFill(['sms_balance' => 100])->save();
        app(TutorSms::class)->send($tutor->tenant, '94771111111', 'Hello', 'receipt', 'RCE-7');

        $this->actingAs($tutor)->get('/sms')->assertOk()
            ->assertSee('99')->assertSee('8001234567')->assertSee('Receipt SMS')->assertSee('RCE-7');

        // Nexora: 1 SMS, Rs. 0.70 from the tutor, Rs. 0.57 cost, Rs. 0.13 profit
        $this->actingAs($this->admin())->get('/admin/sms-payments')->assertOk()
            ->assertSee('Rs. 0.70')->assertSee('Rs. 0.57')->assertSee('Rs. 0.13')->assertSee('99 SMS');

        // Tutors never see the cost
        $this->actingAs($tutor)->get('/sms')->assertDontSee('0.57');
        Sanctum::actingAs($tutor);
        $this->getJson('/api/v1/me/sms')->assertJsonMissingPath('data.cost');
    }

    public function test_dashboard_shows_the_sms_left_and_top_up(): void
    {
        $tutor = $this->tutor();
        $tutor->tenant->forceFill(['sms_balance' => 1399])->save();
        $this->actingAs($tutor->fresh())->get('/dashboard')->assertOk()
            ->assertSee('1,399')->assertSee('Top up')->assertSee(route('sms.index'));

        // No approved sender ID: no SMS card
        $tutor->tenant->forceFill(['sms_sender_status' => 'none'])->save();
        $this->actingAs($tutor->fresh())->get('/dashboard')->assertOk()->assertDontSee('Top up');
    }

    private function tutor(): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now(), 'sms_sender_name' => 'SamanMaths', 'sms_sender_status' => 'approved'])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
    }

    private function admin(): User
    {
        $tenant = Tenant::create(['name' => 'NexoraIT']);
        $user = User::create(['tenant_id' => $tenant->id, 'mobile' => '94768971213', 'name' => 'Admin']);
        $user->forceFill(['is_super_admin' => true])->save();

        $user = $user->fresh();
        $this->withSession([EnsureSuperAdmin::SESSION_KEY => $user->id]);

        return $user;
    }

    private function jpeg(): string
    {
        $image = imagecreatetruecolor(800, 600);
        imagefill($image, 0, 0, imagecolorallocate($image, 240, 240, 240));
        ob_start();
        imagejpeg($image, null, 80);

        return (string) ob_get_clean();
    }
}
