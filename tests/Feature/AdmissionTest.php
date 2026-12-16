<?php

namespace Tests\Feature;

use App\Models\Receipt;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdmissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_tutor_makes_admissions_and_turns_them_off(): void
    {
        Sanctum::actingAs($this->teacher());

        $id = $this->postJson('/api/v1/admissions', ['name' => 'Admission fee', 'amount' => 500])
            ->assertCreated()
            ->assertJsonPath('data.is_active', true)
            ->json('data.id');

        $this->postJson('/api/v1/admissions', ['name' => 'Admission fee', 'amount' => 300])
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $this->putJson("/api/v1/admissions/{$id}", ['name' => 'Admission fee', 'amount' => 600, 'is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.amount', fn ($v) => (float) $v === 600.0)
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/admissions')->assertJsonCount(1, 'data');
    }

    public function test_pay_admissions_gives_rce_numbers_per_tutor(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        [$fee, $card] = $this->admissions();
        $student = $this->student($teacher);

        // The popup: active admissions, nothing paid yet
        $this->getJson("/api/v1/students/{$student->id}/admissions")
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.paid', false);

        $uuid = (string) Str::uuid();
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => $uuid,
            'student_id' => $student->id,
            'items' => [['admission_id' => $fee], ['admission_id' => $card]],
        ])->assertCreated()
            ->assertJsonPath('data.receipt_no', 'RCE-00001')
            ->assertJsonPath('data.total', fn ($v) => (float) $v === 700.0)
            ->assertJsonPath('data.student.name', 'S. Perera')
            ->assertJsonPath('data.tutor.name', 'Saman Sir Maths')
            ->assertJsonCount(2, 'data.items');

        // Same request again (phone retried): the same receipt
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => $uuid, 'student_id' => $student->id, 'items' => [['admission_id' => $fee]],
        ])->assertOk()->assertJsonPath('data.receipt_no', 'RCE-00001');

        $this->getJson("/api/v1/students/{$student->id}/admissions")
            ->assertJsonPath('data.0.paid', true)
            ->assertJsonPath('data.0.receipt_no', 'RCE-00001');

        // Nothing ticked: no receipt
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student->id, 'items' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        // Another tutor starts from RCE-00001 too
        $other = $this->teacher('94775555555', 'Kamal Science');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($other);
        $otherFee = $this->postJson('/api/v1/admissions', ['name' => 'Admission fee', 'amount' => 400])->json('data.id');
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->student($other, 'ST001')->id, 'items' => [['admission_id' => $otherFee]],
        ])->assertCreated()->assertJsonPath('data.receipt_no', 'RCE-00001');

        // ... and cannot use the first tutor's admission or student
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student->id, 'items' => [['admission_id' => $otherFee]],
        ])->assertNotFound();
    }

    public function test_offline_payment_keeps_its_phone_number_and_shows_duplicates(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        [$fee] = $this->admissions();
        $student = $this->student($teacher);
        $student->forceFill(['client_uuid' => $studentUuid = (string) Str::uuid()])->save();

        // Paid on the web
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student->id, 'items' => [['admission_id' => $fee]],
        ])->assertCreated();

        // The phone was offline and took it again (at its own price)
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(),
            'student_client_uuid' => $studentUuid,
            'items' => [['admission_id' => $fee, 'amount' => 450]],
            'offline_receipt_no' => 'OFF-A7K2-0001',
            'paid_at' => now()->subHour()->toIso8601String(),
        ])->assertCreated()
            ->assertJsonPath('data.receipt_no', 'RCE-00002')
            ->assertJsonPath('data.offline_receipt_no', 'OFF-A7K2-0001')
            ->assertJsonPath('data.total', fn ($v) => (float) $v === 450.0)
            ->assertJsonPath('data.items.0.duplicate', true);

        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student->id,
            'items' => [['admission_id' => $fee]], 'offline_receipt_no' => 'bad',
        ])->assertStatus(422)->assertJsonValidationErrors('offline_receipt_no');

        $this->getJson('/api/v1/receipts')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.items.0.duplicate', true)
            ->assertJsonPath('data.1.items.0.duplicate', true);

        // Cancel one: kept in the DB, no longer a duplicate, not income
        $first = Receipt::query()->withoutGlobalScope('tenant')->where('receipt_no', 'RCE-00001')->firstOrFail();
        app(\App\Services\Payments\ReceiptService::class)->cancel($first, $teacher, 'Paid twice');

        $this->getJson('/api/v1/receipts')
            ->assertJsonPath('data.0.items.0.duplicate', false)
            ->assertJsonPath('data.1.cancelled', true)
            ->assertJsonPath('data.1.cancel_reason', 'Paid twice');

        $this->assertSame(2, Receipt::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(450.0, (float) Receipt::query()->withoutGlobalScope('tenant')->valid()->sum('total'));
    }

    public function test_web_admissions_popup_and_printable_receipt(): void
    {
        $this->withoutVite();
        $teacher = $this->teacher();
        $this->actingAs($teacher);

        $this->post('/admissions', ['name' => 'Admission fee', 'amount' => 500])->assertSessionHasNoErrors();
        $this->post('/admissions', ['name' => 'Card fee', 'amount' => 200])->assertSessionHasNoErrors();
        $this->get('/admissions')->assertOk()->assertSee('Card fee');

        $student = $this->student($teacher);
        $ids = \App\Models\Admission::query()->withoutGlobalScope('tenant')->orderBy('id')->pluck('id')->all();

        // The popup after registering
        $this->get("/students/{$student->id}?admission=1")->assertOk()
            ->assertSee('Admissions for S. Perera')
            ->assertSee('Rs. 500.00');

        // Nothing ticked: no receipt
        $this->post("/students/{$student->id}/admissions", ['client_uuid' => (string) Str::uuid()])
            ->assertRedirect("/students/{$student->id}");
        $this->assertSame(0, Receipt::query()->withoutGlobalScope('tenant')->count());

        // Admission fee ticked: receipt RCE-00001
        $response = $this->post("/students/{$student->id}/admissions", ['client_uuid' => (string) Str::uuid(), 'admission_ids' => [$ids[0]]]);
        $receipt = Receipt::query()->withoutGlobalScope('tenant')->firstOrFail();
        $response->assertRedirect("/receipts/{$receipt->id}");

        $this->get("/receipts/{$receipt->id}")->assertOk()->assertSee('RCE-00001')->assertSee('500.00')->assertSee('Print');

        // On the New student page the popup pays by JSON and shows the receipt to print
        $this->withSession(['saved_student' => $student->id])->get('/students/create')->assertOk()
            ->assertSee('Admissions for S. Perera')
            ->assertSee('Add to class');
        $this->postJson("/students/{$student->id}/admissions", ['client_uuid' => (string) Str::uuid(), 'admission_ids' => []])
            ->assertOk()->assertJsonPath('receipt', null);
        // Admission is paid only once: the other admission is refused
        $this->postJson("/students/{$student->id}/admissions", ['client_uuid' => (string) Str::uuid(), 'admission_ids' => [$ids[1]]])
            ->assertStatus(422)->assertJsonValidationErrors('items');

        // Paid: no more "Pay admission", only the paid one shows
        $this->get("/students/{$student->id}")->assertSee('Paid · RCE-00001')->assertDontSee('Not paid')->assertDontSee('Pay admission');

        // A new student (not paid yet) still sees both
        $other = $this->student($teacher, 'SSM002');
        $this->get("/students/{$other->id}")->assertSee('Pay admission')->assertSee('Not paid');

        // Turn the card fee off: it no longer shows
        $this->put("/admissions/{$ids[1]}", ['name' => 'Card fee', 'amount' => 200])->assertSessionHasNoErrors();
        $this->get('/admissions'); // shows the "Card fee saved." message once
        $this->get("/students/{$student->id}")->assertOk()->assertDontSee('Card fee');
    }

    public function test_settings_and_receipt_sms_only_with_an_approved_sender_id(): void
    {
        $sms = $this->sms;

        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);

        $this->getJson('/api/v1/me')
            ->assertJsonPath('tenant.settings.print_receipts', false)
            ->assertJsonPath('tenant.settings.sms_receipts', false);

        $this->putJson('/api/v1/me/settings', ['print_receipts' => true])
            ->assertOk()->assertJsonPath('tenant.settings.print_receipts', true);

        // No sender ID yet: SMS cannot be turned on
        $this->putJson('/api/v1/me/settings', ['sms_receipts' => true])
            ->assertStatus(422)->assertJsonValidationErrors('sms_receipts');

        [$fee] = $this->admissions();
        $student = $this->student($teacher);

        $teacher->tenant->forceFill(['sms_sender_name' => 'SamanMaths', 'sms_sender_status' => 'approved', 'sms_balance' => 100])->save();
        $this->putJson('/api/v1/me/settings', ['sms_receipts' => true])
            ->assertOk()->assertJsonPath('tenant.settings.sms_receipts', true);

        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student->id, 'items' => [['admission_id' => $fee]],
        ])->assertCreated()->assertJsonPath('data.sms_status', 'sent');

        $this->assertSame(['94771111111'], $sms->sent[0]['to']);
        $this->assertStringContainsString('RCE-00001', $sms->sent[0]['message']);
        $this->assertSame('SamanMaths', $sms->sent[0]['sender']);

        // Admission is paid once: refused (online)
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student->id, 'items' => [['admission_id' => $fee]],
        ])->assertStatus(422)->assertJsonPath('errors.items.0', 'S. Perera already paid the admission (RCE-00001). Admission is paid only once.');

        // SMS off: nothing sent
        $this->putJson('/api/v1/me/settings', ['sms_receipts' => false])->assertOk();
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->student($teacher, 'ST009')->id, 'items' => [['admission_id' => $fee]],
        ])->assertCreated()->assertJsonPath('data.sms_status', null);
        $this->assertCount(1, $sms->sent);
    }

    public function test_students_who_paid_no_admission_yet(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        // Two choices: normal fee or a Rs. 0 offer
        $normal = $this->postJson('/api/v1/admissions', ['name' => 'Student Register Admission', 'amount' => 500])->json('data.id');
        $offer = $this->postJson('/api/v1/admissions', ['name' => 'Offer Student Registration', 'amount' => 0])->json('data.id');
        $this->postJson('/api/v1/admissions', ['name' => 'Card replace fee', 'amount' => 150, 'type' => 'card_replace']);

        $kasun = $this->student($teacher, 'ST003');
        $darshani = $this->student($teacher, 'ST004');
        $suni = $this->student($teacher, 'ST005');
        \Illuminate\Support\Facades\DB::table('students')->where('id', $suni->id)->update(['initial_name' => 'Suni Perera']);

        // Darshani paid the normal fee, Suni took the offer; Kasun paid nothing
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $darshani->id, 'items' => [['admission_id' => $normal]],
        ])->assertCreated();
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $suni->id, 'items' => [['admission_id' => $offer]],
        ])->assertCreated();

        // Darshani paid the normal fee: the offer cannot be paid as well
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $darshani->id, 'items' => [['admission_id' => $offer]],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->getJson('/api/v1/admissions/unpaid')
            ->assertOk()
            ->assertJsonPath('students', 1)
            ->assertJsonPath('data.0.student.card_number', 'ST003')
            ->assertJsonCount(2, 'data.0.admissions');

        // A cancelled receipt counts as not paid
        \App\Models\Receipt::query()->withoutGlobalScope('tenant')->where('student_id', $suni->id)->update(['cancelled_at' => now()]);
        $this->getJson('/api/v1/admissions/unpaid')->assertJsonPath('students', 2);

        // Search by name or (scanned) card
        $this->getJson('/api/v1/admissions/unpaid?search=suni')->assertJsonPath('students', 1)->assertJsonPath('data.0.student.card_number', 'ST005');
        $this->getJson('/api/v1/admissions/unpaid?search='.urlencode('{"name":"nexora_tutor","qr_code":"st003"}'))->assertJsonPath('students', 1);
    }

    private function teacher(string $mobile = '94771234567', string $name = 'Saman Sir Maths'): User
    {
        $tenant = Tenant::create(['name' => $name]);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => 'Saman'])->fresh();
    }

    /** @return array{0: int, 1: int} */
    private function admissions(): array
    {
        return [
            $this->postJson('/api/v1/admissions', ['name' => 'Admission fee', 'amount' => 500])->json('data.id'),
            $this->postJson('/api/v1/admissions', ['name' => 'Card fee', 'amount' => 200])->json('data.id'),
        ];
    }

    public function test_web_unpaid_admissions_list_and_pay(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $normal = $this->postJson('/api/v1/admissions', ['name' => 'Student Register Admission', 'amount' => 500])->json('data.id');
        $this->postJson('/api/v1/admissions', ['name' => 'Offer Student Registration', 'amount' => 0]);
        $kasun = $this->student($teacher, 'ST003');
        $paid = $this->student($teacher, 'ST004');
        $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $paid->id, 'items' => [['admission_id' => $normal]],
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        $this->get('/unpaid-admissions')->assertOk()
            ->assertSee('ST003')->assertDontSee('ST004')
            ->assertSee('From Rs. 0.00')
            ->assertSee('Offer Student Registration');
        $this->get('/unpaid-admissions?search=nobody')->assertSee('No unpaid student found');

        // Pay from the list: receipt, "Next" back to the list
        $response = $this->post("/students/{$kasun->id}/admissions", [
            'client_uuid' => (string) Str::uuid(), 'admission_ids' => [$normal], 'back' => 'unpaid',
        ]);
        $receipt = Receipt::query()->withoutGlobalScope('tenant')->latest('id')->firstOrFail();
        $response->assertRedirect("/receipts/{$receipt->id}?next=unpaid");
        $this->get("/receipts/{$receipt->id}?next=unpaid")->assertSee(route('unpaid.index'));

        $this->get('/unpaid-admissions')->assertSee('Everyone who joined this month has paid');

        // Paid this month: list + total
        $this->get('/unpaid-admissions?tab=paid')->assertOk()
            ->assertSee('Admission total')->assertSee('Rs. 1,000.00')
            ->assertSee($receipt->receipt_no)->assertSee('Student Register Admission');

        // Another month: nothing
        $this->get('/unpaid-admissions?tab=paid&month=2020-01')->assertSee('No admission paid this month');
        // Every month
        $this->get('/unpaid-admissions?tab=paid&month=all')->assertSee('All months')->assertSee('Rs. 1,000.00');

        // Excel
        $xlsx = $this->get('/unpaid-admissions/export?tab=paid&format=xlsx');
        $xlsx->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $zip = new \ZipArchive;
        $zip->open($xlsx->baseResponse->getFile()->getPathname());
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString($receipt->receipt_no, $sheet);
        $this->assertStringContainsString('<v>1000</v>', $sheet);
        $zip->close();

        // PDF (print page)
        $this->get('/unpaid-admissions/export?tab=paid&format=pdf')->assertOk()
            ->assertSee('Admissions paid')->assertSee('Save as PDF')->assertSee('Rs. 1,000.00');
        $this->get('/unpaid-admissions/export?tab=unpaid&format=pdf')->assertOk()->assertSee('Admissions not paid');
    }

    public function test_web_admission_type_new_student_or_card_replace(): void
    {
        $teacher = $this->teacher();
        $this->actingAs($teacher);

        $this->post('/admissions', ['name' => 'Register fee', 'amount' => 1000])->assertSessionHasNoErrors();
        $this->post('/admissions', ['name' => 'Card replace fee', 'amount' => 300, 'type' => 'card_replace'])->assertSessionHasNoErrors();
        $this->post('/admissions', ['name' => 'Bad', 'amount' => 1, 'type' => 'other'])->assertSessionHasErrorsIn('add', 'type');

        $card = \App\Models\Admission::query()->withoutGlobalScope('tenant')->where('name', 'Card replace fee')->firstOrFail();
        $this->assertSame('card_replace', $card->type);
        $this->assertSame('new_student', \App\Models\Admission::query()->withoutGlobalScope('tenant')->where('name', 'Register fee')->value('type'));

        $this->get('/admissions')->assertOk()->assertSee('New student')->assertSee('Card replace')->assertSee('Card replace fee');

        // Change the type later
        $this->put("/admissions/{$card->id}", ['name' => 'Card replace fee', 'amount' => 300, 'type' => 'new_student', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('new_student', $card->fresh()->type);
    }

    private function student(User $teacher, string $card = 'SSM001'): Student
    {
        $id = DB::table('students')->insertGetId([
            'tenant_id' => $teacher->tenant_id, 'card_number' => $card, 'initial_name' => 'S. Perera',
            'gender' => 'male', 'guardian_mobile' => '94771111111', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Student::query()->withoutGlobalScope('tenant')->findOrFail($id);
    }
}
