<?php

namespace Tests\Feature;

use App\Models\ReceiptItem;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Classes at an institute: the fee is split; a % change counts from now */
class TutorShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_split_adds_up(): void
    {
        $this->assertSame([800.0, 200.0], ReceiptItem::split(1000, 80));
        $this->assertSame([1000.0, 0.0], ReceiptItem::split(1000, 100));
        $this->assertSame([666.67, 333.33], ReceiptItem::split(1000, 66.667));
        [$t, $i] = ReceiptItem::split(1250, 72.5);
        $this->assertEqualsWithDelta(1250, $t + $i, 0.001);
    }

    public function test_class_fee_split_and_reports(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Colombo'));
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        $body = [
            'name' => 'Institute Maths', 'tutor_percent' => 80,
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-03',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 1000]],
            ]],
        ];
        $class = $this->postJson('/api/v1/classes', $body)->assertCreated()
            ->assertJsonPath('data.tutor_percent', fn ($v) => (float) $v === 80.0)->json('data');
        $category = $class['categories'][0];

        // A student: admission Rs 500 is 100% the tutor's, the class fee is split
        $student = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $enrollment = $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student, 'class_category_id' => $category['id'],
            'fee_option_id' => $category['fee_options'][0]['id'],
        ])->assertCreated()->json('data.id');

        $pay = fn (string $month) => $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student,
            'items' => [['enrollment_id' => $enrollment, 'month' => $month]],
        ])->assertCreated();

        $pay('2027-01');
        $item = ReceiptItem::query()->withoutGlobalScopes()->latest('id')->first();
        $this->assertSame([800.0, 200.0], [(float) $item->tutor_amount, (float) $item->institute_amount]);

        // The % changes to 70: only payments from now
        $body['tutor_percent'] = 70;
        $body['categories'][0]['id'] = $category['id'];
        $body['categories'][0]['fee_options'][0]['id'] = $category['fee_options'][0]['id'];
        $this->putJson("/api/v1/classes/{$class['id']}", $body)->assertOk()->assertJsonPath('data.tutor_percent', fn ($v) => (float) $v === 70.0);
        $pay('2027-02');

        $items = ReceiptItem::query()->withoutGlobalScopes()->orderBy('id')->get();
        $this->assertSame([800.0, 700.0], $items->map(fn ($i) => (float) $i->tutor_amount)->all());
        $this->assertSame([200.0, 300.0], $items->map(fn ($i) => (float) $i->institute_amount)->all());

        // Reports
        $this->getJson('/api/v1/reports/class?month=2027-01&category='.$category['id'])->assertOk()
            ->assertJsonPath('data.collected', fn ($v) => (float) $v === 1000.0)
            ->assertJsonPath('data.institute', fn ($v) => (float) $v === 200.0)
            ->assertJsonPath('data.tutor_share', fn ($v) => (float) $v === 800.0);

        app(\App\Support\TenantContext::class)->set($tenant);
        $income = app(\App\Services\Reports\Reports::class)->monthlyIncome('2027-01');
        app(\App\Support\TenantContext::class)->forget();
        $this->assertSame(2000.0, $income['totals']['total']);
        $this->assertSame(500.0, $income['totals']['institute']);
        $this->assertSame(1500.0, $income['totals']['tutor']);
        $this->assertSame(1500.0, $income['totals']['net']);
        $this->assertSame(500.0, $income['by_class'][0]['institute']);

        $this->withSession([])->actingAs($teacher)->get('/reports/income?month=2027-01')->assertOk()
            ->assertSee('Your share')->assertSee('Institute share')->assertSee('Rs. 1,500.00');

        // Monthly profit (January): both payments were made in January:
        // Rs 2000 taken, institute 200 + 300, the tutor 1500. January's fee: 1000 (800 / 200)
        $this->getJson('/api/v1/reports/monthly-profit?month=2027-01')->assertOk()
            ->assertJsonPath('data.money.total', 2000)
            ->assertJsonPath('data.money.institute', 500)
            ->assertJsonPath('data.money.income', 1500)
            ->assertJsonPath('data.classes.0.name', 'Institute Maths · Theory')
            ->assertJsonPath('data.classes.0.collected', 1000)
            ->assertJsonPath('data.classes.0.institute', 200)
            ->assertJsonPath('data.classes.0.tutor', 800)
            ->assertJsonPath('data.classes.0.tutor_percent', 70) // the class is at 70% now
            ->assertJsonPath('data.can_add', 1500);

        // Expenses: not more than the tutor's income (1500, not the 2000 taken)
        $this->postJson('/api/v1/expenses', ['date' => '2027-01-10', 'category' => 'Hall rent', 'amount' => 1600])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->postJson('/api/v1/expenses', ['date' => '2027-01-10', 'category' => 'Hall rent', 'amount' => 500])->assertCreated();
        $this->getJson('/api/v1/reports/monthly-profit?month=2027-01')->assertOk()
            ->assertJsonPath('data.money.expenses', 500)
            ->assertJsonPath('data.money.profit', 1000)
            ->assertJsonPath('data.can_add', 1000)
            ->assertJsonPath('data.expenses.0.category', 'Hall rent');

        // Empty = 100%
        unset($body['tutor_percent'], $body['categories'][0]['id'], $body['categories'][0]['fee_options'][0]['id']);
        $body['name'] = 'Home class';
        $this->postJson('/api/v1/classes', $body)->assertCreated()->assertJsonPath('data.tutor_percent', fn ($v) => (float) $v === 100.0);
        $this->postJson('/api/v1/classes', ['tutor_percent' => 0] + $body)->assertStatus(422);
    }
}
