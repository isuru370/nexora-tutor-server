<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_class_month_income_and_daily_reports(): void
    {
        $this->at('2027-01-05 10:00');
        $tenant = Tenant::create(['name' => 'Success Academy']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Acc 2028 AL', 'grade' => '12', 'subject' => 'Accounting',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-03',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2600]],
            ]],
        ])->assertCreated()->json('data');
        $theory = $class['categories'][0];

        $ids = [];
        foreach (['ST001' => 'A. Perera', 'ST002' => 'B. Silva', 'ST003' => 'C. Fernando', 'ST004' => 'D. Bandara'] as $card => $name) {
            $id = DB::table('students')->insertGetId([
                'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => $card, 'initial_name' => $name,
                'gender' => 'male', 'guardian_mobile' => '94771111111', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $free = $card === 'ST003';
            $ids[$card] = [$id, $this->postJson('/api/v1/enrollments', array_filter([
                'client_uuid' => (string) Str::uuid(), 'student_id' => $id, 'class_category_id' => $theory['id'],
                'fee_option_id' => $free ? null : $theory['fee_options'][0]['id'], 'free_card' => $free ?: null,
            ]))->assertCreated()->json('data.id')];
        }

        // A pays January by bank transfer
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $ids['ST001'][0], 'payment_method' => 'bank_transfer',
            'items' => [['enrollment_id' => $ids['ST001'][1], 'month' => '2027-01']],
        ])->assertCreated();

        // 9 Jan: A, B, C came. 16 Jan: nobody.
        $this->at('2027-01-09 08:30');
        foreach (['ST001', 'ST002', 'ST003'] as $card) {
            $this->postJson('/api/v1/attendance', [
                'client_uuid' => (string) Str::uuid(), 'student_id' => $ids[$card][0], 'class_category_id' => $theory['id'], 'date' => '2027-01-09',
            ])->assertCreated();
        }

        $this->at('2027-01-20 10:00');
        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        // Monthly class attendance & fees
        $this->get('/reports?month=2027-01&category='.$theory['id'])->assertOk()
            ->assertSeeInOrder(['3', 'Class days'])          // 2, 9, 16 Jan
            ->assertSee('A. Perera')->assertSee('Present, not paid')
            ->assertSee('Free card')->assertSee('Unpaid')
            ->assertSee('2,600.00')
            ->assertSee('37.5%');                              // 3 came of 8 (9 and 16 Jan x 4; joined after 2 Jan)
        $this->get('/reports/class?format=pdf&month=2027-01&category='.$theory['id'])->assertOk()->assertSee('Save as PDF')->assertSee('Success Academy');
        $this->get('/reports/class?format=xlsx&month=2027-01&category='.$theory['id'])->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // The same sheet for the phone (JSON)
        Sanctum::actingAs($teacher);
        $this->getJson('/api/v1/reports/class?month=2027-01&category='.$theory['id'])->assertOk()
            ->assertJsonPath('data.class_name', 'Acc 2028 AL')
            ->assertJsonPath('data.month_label', 'January 2027')
            ->assertJsonPath('data.monthly', true)
            ->assertJsonCount(3, 'data.days')
            ->assertJsonPath('data.days.1.label', '9 Jan')
            ->assertJsonCount(4, 'data.rows')
            ->assertJsonPath('data.rows.0.name', 'A. Perera')
            ->assertJsonPath('data.rows.0.new', true)
            ->assertJsonPath('data.rows.0.status', 'paid')
            ->assertJsonPath('data.rows.0.marks', [null, true, false])   // joined after 2 Jan
            ->assertJsonPath('data.rows.1.status', 'unpaid')
            ->assertJsonPath('data.rows.1.alert', true)                   // came, not paid
            ->assertJsonPath('data.rows.2.status', 'free')
            ->assertJsonPath('data.percent', 37.5)
            ->assertJsonPath('data.counts.paid', 1)
            ->assertJsonPath('data.alerts', 1)
            ->assertJsonPath('data.collected', fn ($v) => (float) $v === 2600.0);
        $this->getJson('/api/v1/reports/class')->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        // Monthly income
        $this->get('/reports/income?month=2027-01')->assertOk()
            ->assertSee('Income')->assertSee('Profit')->assertSee('Rs. 2,600.00')->assertSee('Bank transfer')->assertSee('Acc 2028 AL · Theory');
        $this->get('/reports/income?month=2027-02')->assertSee('No class fees this month.');

        // Daily attendance (date range)
        $this->get('/reports/daily-attendance?from=2027-01-01&to=2027-01-20')->assertOk()
            ->assertSee('Sat, 9 Jan')->assertSee('Sat, 16 Jan')->assertSee('37.5%');   // 3 came of 8
        $this->get('/reports/daily-attendance?format=xlsx&from=2027-01-01&to=2027-01-20')->assertOk();

        // Saturday 23 Jan, 07:00: today's 08:00 class has not ended, so nobody is "absent" yet
        $this->at('2027-01-23 07:00');
        $this->get('/reports/daily-attendance?from=2027-01-01&to=2027-01-23')->assertOk()
            ->assertDontSee('Sat, 23 Jan')->assertSee('37.5%');
        $this->at('2027-01-23 10:30');
        $this->get('/reports/daily-attendance?from=2027-01-01&to=2027-01-23')->assertSee('Sat, 23 Jan')->assertSee('25.0%');  // 3 of 12
        $this->at('2027-01-20 10:00');

        // Class summary (January): 3 paying students x 2,600 expected, A paid
        $this->get('/reports/summary?month=2027-01')->assertOk()
            ->assertSee('Acc 2028 AL · Theory')->assertSee('7,800.00')->assertSee('2,600.00')->assertSee('5,200.00');
        $this->get('/reports/summary?format=xlsx&month=2027-01')->assertOk();
        // The app dashboard: the same numbers per class
        $this->getJson('/api/v1/reports/fee-summary?month=2027-01')->assertOk()
            ->assertJsonPath('data.month_label', 'January 2027')
            ->assertJsonPath('data.expected', 7800)
            ->assertJsonPath('data.collected', 2600)
            ->assertJsonPath('data.due', 5200)
            ->assertJsonPath('data.classes.0.name', 'Acc 2028 AL · Theory')
            ->assertJsonPath('data.classes.0.students', 4)
            ->assertJsonPath('data.classes.0.free', 1)
            ->assertJsonPath('data.classes.0.paid_students', 1);
        $this->getJson('/api/v1/reports/fee-summary?month=2027-13')->assertStatus(422);

        // One class from the Class dropdown (no class-name search box any more)
        $this->get('/reports/summary?month=2027-01&class='.$class['id'])->assertOk()
            ->assertSee('Acc 2028 AL · Theory')->assertSee('7,800.00')
            ->assertSee('name="class"', false)->assertDontSee('placeholder="Class name"', false);
        $this->get('/reports/summary?month=2027-01&class=999999')->assertOk()->assertDontSee('Acc 2028 AL · Theory');

        // Fee dues: B and D owe January (A paid, C free card)
        $this->get('/reports/dues')->assertOk()
            ->assertSee('B. Silva')->assertSee('D. Bandara')->assertDontSee('A. Perera')->assertDontSee('C. Fernando')
            ->assertSee('Rs. 5,200.00');
        $this->get('/reports/dues?format=pdf')->assertOk()->assertSee('Fee dues');

        // Students by class
        $this->get('/reports/students')->assertOk()->assertSee('Acc 2028 AL · Theory')->assertSee('4 students')->assertSee('Free card');
        $this->get('/reports/students?format=xlsx')->assertOk();

        // The menu links the admission and card replace reports too
        $this->get('/reports')->assertSee('Fee dues')->assertSee('Card replace')->assertSee('Admissions');

        // Daily income (date range)
        $this->get('/reports/daily-income?from=2027-01-01&to=2027-01-10')->assertOk()->assertSee('Tue, 5 Jan')->assertSee('2,600.00');
        $this->get('/reports/daily-income?format=pdf&from=2027-01-01&to=2027-01-10')->assertOk()->assertSee('Daily income - 1 Jan 2027 - 10 Jan 2027');
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Colombo'));
    }
}
