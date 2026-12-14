<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSuperAdmin;
use App\Models\SmsSenderPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SmsSenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        PlatformSettings::save(['bank_name' => 'Commercial Bank', 'bank_account_number' => '8001234567']);
    }

    public function test_tutor_accepts_pays_and_nexora_checks_the_receipt(): void
    {
        $tutor = $this->tutor();
        $token = $tutor->createToken('app')->plainTextToken;

        // Must tick "accept"
        $this->withToken($token)->postJson('/api/v1/me/sms-sender', ['sender_name' => 'SamanMaths'])
            ->assertStatus(422)->assertJsonValidationErrors('accept');

        $this->withToken($token)->postJson('/api/v1/me/sms-sender', ['sender_name' => 'Saman Maths!', 'accept' => true])
            ->assertStatus(422)->assertJsonValidationErrors('sender_name');

        // More than 11 letters: says how many were typed
        $this->withToken($token)->postJson('/api/v1/me/sms-sender', ['sender_name' => 'SamanMathsClass', 'accept' => true])
            ->assertStatus(422)
            ->assertJsonPath('errors.sender_name.0', fn ($m) => str_contains($m, 'Max 11 letters, you typed 15'));

        // Exactly 11 is fine
        $this->assertNull(\App\Services\Sms\SmsSenderService::nameError('SamanMaths1'));

        $this->withToken($token)->postJson('/api/v1/me/sms-sender', ['sender_name' => 'SamanMaths', 'accept' => true])
            ->assertOk()
            ->assertJsonPath('tenant.sms_sender.status', 'payment')
            ->assertJsonPath('sms_pricing.bank.account_number', '8001234567');

        // A tiny picture cannot be read
        $this->withToken($token)->postJson('/api/v1/me/sms-sender/receipt', ['receipt' => base64_encode($this->jpeg(120, 90))])
            ->assertStatus(422)->assertJsonValidationErrors('receipt');

        $this->withToken($token)->postJson('/api/v1/me/sms-sender/receipt', ['receipt' => 'data:image/jpeg;base64,'.base64_encode($this->jpeg(900, 1200))])
            ->assertOk()
            ->assertJsonPath('tenant.sms_sender.status', 'requested')
            ->assertJsonPath('tenant.sms_sender.receipt.status', 'pending')
            ->assertJsonPath('tenant.sms_sender.receipt.amount', fn ($v) => (float) $v === 4800.0);

        $payment = SmsSenderPayment::query()->firstOrFail();
        $this->assertSame('image/jpeg', $payment->receipt_mime);
        $this->assertSame('SamanMaths', $payment->sender_name);

        // Cannot send another while Nexora checks
        $this->withToken($token)->postJson('/api/v1/me/sms-sender/receipt', ['receipt' => base64_encode($this->jpeg(900, 1200))])
            ->assertStatus(422);

        // Admin: list, picture, "not clear" needs a note
        $this->app['auth']->forgetGuards();
        $admin = $this->admin();
        $this->actingAs($admin)->withSession([EnsureSuperAdmin::SESSION_KEY => $admin->id]);

        $this->get('/admin/sms-payments')->assertOk()->assertSee('Saman Sir Maths')->assertSee('SamanMaths')->assertSee('To check');
        $this->get("/admin/sms-payments/{$payment->id}/receipt")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/admin')->assertSee('Receipt to check');

        $this->post("/admin/sms-payments/{$payment->id}", ['decision' => 'unclear'])->assertSessionHasErrors('note');
        $this->post("/admin/sms-payments/{$payment->id}", ['decision' => 'unclear', 'note' => 'The amount cannot be read.'])
            ->assertSessionHasNoErrors();

        $tenant = $tutor->tenant->fresh();
        $this->assertSame('payment', $tenant->sms_sender_status);
        $this->assertSame('The amount cannot be read.', $tenant->sms_sender_note);

        // Tutor sends a clear PDF this time
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertJsonPath('tenant.sms_sender.note', 'The amount cannot be read.');
        $this->withToken($token)->postJson('/api/v1/me/sms-sender/receipt', ['receipt' => base64_encode("%PDF-1.4\n% bank receipt\n%%EOF")])
            ->assertOk()->assertJsonPath('tenant.sms_sender.status', 'requested');

        $pdf = SmsSenderPayment::query()->latest('id')->firstOrFail();
        $this->assertSame('application/pdf', $pdf->receipt_mime);

        $this->actingAs($admin)->withSession([EnsureSuperAdmin::SESSION_KEY => $admin->id]);
        $this->post("/admin/sms-payments/{$pdf->id}", ['decision' => 'ok'])->assertSessionHasNoErrors();

        $this->assertSame('approved', $tenant->fresh()->sms_sender_status);
        $this->assertSame('approved', $pdf->fresh()->status);
        $this->post("/admin/sms-payments/{$pdf->id}", ['decision' => 'ok'])->assertSessionHasErrors('note');
    }

    public function test_the_web_pages_show_prices_bank_and_upload(): void
    {
        $tutor = $this->tutor();
        $this->actingAs($tutor);

        // Dashboard card + prices in Sinhala, not a Nexora fee
        $this->get('/classes')->assertOk()->assertSee('Sender ID');
        $this->get('/sms-sender')->assertOk()
            ->assertSee('4,800.00')
            ->assertSee('Nexora පද්ධතියේ ගාස්තුවක් නොවේ', false);

        // Pay page only after accepting
        $this->get('/sms-sender/pay')->assertRedirect('/sms-sender');

        $this->post('/sms-sender', ['sender_name' => 'SamanMaths'])->assertSessionHasErrors('accept');
        $this->post('/sms-sender', ['sender_name' => 'SamanMaths', 'accept' => '1'])->assertRedirect('/sms-sender/pay');

        $this->get('/sms-sender/pay')->assertOk()->assertSee('8001234567')->assertSee('Commercial Bank');

        $file = UploadedFile::fake()->createWithContent('receipt.jpg', $this->jpeg(1000, 1400));
        $this->post('/sms-sender/receipt', ['receipt' => $file])->assertRedirect('/sms-sender');

        $this->assertSame('requested', $tutor->tenant->fresh()->sms_sender_status);
        $this->get('/sms-sender')->assertSee('පරීක්ෂා කරනවා', false);
    }

    public function test_another_tutor_cannot_upload_for_you_and_unapproved_tutors_cannot_start(): void
    {
        $tenant = Tenant::create(['name' => 'New Tutor']);
        $tenant->forceFill(['status' => 'pending', 'profile_completed_at' => now()])->save();
        $pending = User::create(['tenant_id' => $tenant->id, 'mobile' => '94775555555', 'name' => 'New']);

        $this->withToken($pending->createToken('app')->plainTextToken)
            ->postJson('/api/v1/me/sms-sender', ['sender_name' => 'NewTutor', 'accept' => true])
            ->assertForbidden();

        // Receipt before accepting
        $this->app['auth']->forgetGuards();
        $this->withToken($this->tutor()->createToken('app')->plainTextToken)
            ->postJson('/api/v1/me/sms-sender/receipt', ['receipt' => base64_encode($this->jpeg(900, 900))])
            ->assertStatus(422)->assertJsonValidationErrors('receipt');
    }

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 240, 240, 240));
        ob_start();
        imagejpeg($image, null, 80);

        return (string) ob_get_clean();
    }

    private function tutor(): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
    }

    private function admin(): User
    {
        $tenant = Tenant::create(['name' => 'NexoraIT']);
        $user = User::create(['tenant_id' => $tenant->id, 'mobile' => '94768971213', 'name' => 'Admin']);
        $user->forceFill(['is_super_admin' => true])->save();

        return $user->fresh();
    }
}
