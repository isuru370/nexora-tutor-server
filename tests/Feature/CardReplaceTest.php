<?php

namespace Tests\Feature;

use App\Models\CardReplacement;
use App\Models\IdCard;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CardReplaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_lost_card_with_the_replace_fee(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);

        $joinFee = $this->postJson('/api/v1/admissions', ['name' => 'Admission fee', 'amount' => 500])->json('data.id');
        $cardFee = $this->postJson('/api/v1/admissions', ['name' => 'Card replace fee', 'amount' => 150, 'type' => 'card_replace'])
            ->assertJsonPath('data.type', 'card_replace')->json('data.id');

        $this->getJson('/api/v1/admissions?type=card_replace')->assertJsonCount(1, 'data');

        $studentId = $this->student($teacher);

        // The new student popup shows only the new student admissions
        $this->getJson("/api/v1/students/{$studentId}/admissions")
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $joinFee);

        // A join fee is not a card fee
        $this->postJson('/api/v1/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST001', 'new_card' => 'ST002', 'reason' => 'lost', 'admission_ids' => [$joinFee],
        ])->assertStatus(422)->assertJsonValidationErrors('admission_ids');

        // Scanned old card (QR JSON), typed new card, fee ticked
        $uuid = (string) Str::uuid();
        $this->postJson('/api/v1/cards/replace', [
            'client_uuid' => $uuid,
            'old_card' => '{"name":"nexora_tutor","qr_code":"ST001"}',
            'new_card' => 'st002',
            'reason' => 'lost',
            'admission_ids' => [$cardFee],
        ])->assertCreated()
            ->assertJsonPath('student.card_number', 'ST002')
            ->assertJsonPath('replacement.reason', 'lost')
            ->assertJsonPath('receipt.receipt_no', 'RCE-00001')
            ->assertJsonPath('receipt.items.0.description', 'Card replace fee (ST002)')
            ->assertJsonPath('receipt.total', fn ($v) => (float) $v === 150.0);

        // Sent twice: the same answer, nothing new
        $this->postJson('/api/v1/cards/replace', [
            'client_uuid' => $uuid, 'old_card' => 'ST001', 'new_card' => 'ST002', 'reason' => 'lost', 'admission_ids' => [$cardFee],
        ])->assertOk()->assertJsonPath('receipt.receipt_no', 'RCE-00001');

        $this->assertNotNull(IdCard::query()->withoutGlobalScope('tenant')->where('number', 'ST001')->value('disabled_at'));
        $this->assertSame(1, CardReplacement::query()->withoutGlobalScope('tenant')->count());

        // The old card no longer finds the student
        $this->postJson('/api/v1/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST001', 'new_card' => 'ST003', 'reason' => 'damaged',
        ])->assertStatus(422)->assertJsonValidationErrors('old_card');

        // Damaged, free (nothing ticked): no receipt
        $this->postJson('/api/v1/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST002', 'new_card' => 'ST003', 'reason' => 'damaged', 'note' => 'Torn',
        ])->assertCreated()
            ->assertJsonPath('receipt', null)
            ->assertJsonPath('replacement.note', 'Torn');
    }

    public function test_checks_reason_and_new_card(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $this->student($teacher);

        $this->postJson('/api/v1/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST001', 'new_card' => 'ST002', 'reason' => 'eaten',
        ])->assertStatus(422)->assertJsonValidationErrors('reason');

        // Not one of this tutor's cards
        $this->postJson('/api/v1/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST001', 'new_card' => 'XX999', 'reason' => 'lost',
        ])->assertStatus(422)->assertJsonValidationErrors('new_card');
    }

    public function test_replace_a_card_from_the_web(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $cardFee = $this->postJson('/api/v1/admissions', ['name' => 'Card replace fee', 'amount' => 150, 'type' => 'card_replace'])->json('data.id');
        $studentId = $this->student($teacher);

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        $this->get("/students/{$studentId}")->assertSee('Replace card');
        $this->get('/cards/replace?card=ST001')->assertOk()->assertSee('Card replace fee')->assertSee('Rs. 150.00');

        // The old card finds the student (typed or scanned)
        $this->getJson('/students/find?exact=1&q=st001')->assertJsonPath('data.0.id', $studentId);
        $this->getJson('/students/find?exact=1&q='.urlencode('{"name":"nexora_tutor","qr_code":"ST001"}'))->assertJsonPath('data.0.name', 'S. Perera');
        $this->getJson('/students/find?exact=1&q=ST00')->assertJsonCount(0, 'data');

        // Paid: to the receipt
        $response = $this->post('/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST001', 'new_card' => 'ST002', 'reason' => 'lost', 'admission_ids' => [$cardFee],
        ]);
        $receiptId = DB::table('receipts')->value('id');
        $response->assertRedirect("/receipts/{$receiptId}")
            ->assertSessionHas('status', 'S. Perera: new card ST002 (old card ST001 no longer works).');
        $this->get("/receipts/{$receiptId}")->assertSee('Card replace fee (ST002)');
        $this->get("/students/{$studentId}")->assertSee('RCE-00001')->assertSee('Card replace');

        // Free: to the student
        $this->post('/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST002', 'new_card' => 'ST003', 'reason' => 'damaged',
        ])->assertRedirect("/students/{$studentId}");

        // Errors back to the form
        $this->from('/cards/replace')->post('/cards/replace', [
            'client_uuid' => (string) Str::uuid(), 'old_card' => 'ST001', 'new_card' => 'ST009', 'reason' => 'lost',
        ])->assertRedirect('/cards/replace')->assertSessionHasErrors('old_card');

        $this->get('/cards/replace')->assertSee('Recently replaced')->assertSee('ST003');

        // Report: this month, 2 replaced (1 paid Rs. 150, 1 free)
        $this->get('/cards/report')->assertOk()
            ->assertSee('Card replace report')->assertSee('Fee dues')
            ->assertSee('Cards replaced')->assertSee('Rs. 150.00')->assertSee('1 paid · 1 free')
            ->assertSee('Lost 1')->assertSee('Damaged 1');
        $this->get('/cards/report?month=2020-01')->assertSee('No cards replaced this month');
        $this->get('/cards/report/export?format=pdf')->assertOk()->assertSee('Card replace -')->assertSee('Rs. 150.00');
        $this->get('/cards/report/export?format=xlsx')->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    private function teacher(): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now(), 'card_prefix' => 'ST'])->save();

        foreach (['ST001', 'ST002', 'ST003'] as $i => $number) {
            DB::table('id_cards')->insert([
                'tenant_id' => $tenant->id, 'number' => $number, 'sequence' => $i + 1,
                'printed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
    }

    private function student(User $teacher): int
    {
        $id = DB::table('students')->insertGetId([
            'tenant_id' => $teacher->tenant_id, 'card_number' => 'ST001', 'initial_name' => 'S. Perera',
            'gender' => 'male', 'guardian_mobile' => '94771111111', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('id_cards')->where('number', 'ST001')->update(['student_id' => $id]);

        return $id;
    }
}
