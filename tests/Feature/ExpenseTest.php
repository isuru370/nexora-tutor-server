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

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_expenses_and_profit_in_reports(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00', 'Asia/Colombo'));
        $tenant = Tenant::create(['name' => 'Success Academy']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        // Income: an admission of Rs. 5,000 on 20 Jan
        $fee = $this->postJson('/api/v1/admissions', ['name' => 'Admission', 'amount' => 5000])->json('data.id');
        $student = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001', 'initial_name' => 'A. Perera',
            'gender' => 'male', 'guardian_mobile' => '94771111111', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/api/v1/receipts/admissions', ['client_uuid' => (string) Str::uuid(), 'student_id' => $student, 'items' => [['admission_id' => $fee]]])->assertCreated();

        // API
        $this->postJson('/api/v1/expenses', ['date' => '2027-01-31', 'category' => 'Printing & tutes', 'amount' => 300])->assertCreated();
        $this->getJson('/api/v1/expenses?month=2027-01')->assertJsonPath('total', fn ($v) => (float) $v === 300.0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        // Web: add, change, remove
        $this->post('/expenses', ['date' => '2027-01-05', 'category' => 'Hall rent', 'description' => 'January', 'amount' => 1200, 'payment_method' => 'bank_transfer'])
            ->assertRedirect('/expenses?month=2027-01')->assertSessionHas('status', 'Expense added.');
        $this->from('/expenses')->post('/expenses', ['date' => '2027-01-05', 'category' => '', 'amount' => 0])->assertSessionHasErrors(['category', 'amount']);
        $id = DB::table('expenses')->where('category', 'Hall rent')->value('id');
        $this->put("/expenses/{$id}", ['date' => '2027-01-05', 'category' => 'Hall rent', 'amount' => 1000])->assertRedirect();

        // Not more than the month's income (5,000 - 1,300 = 3,700 left)
        $this->from('/expenses')->post('/expenses', ['date' => '2027-01-10', 'category' => 'Staff salary', 'amount' => 3800])
            ->assertSessionHasErrors(['amount' => 'Expenses cannot be more than the income of January 2027. Income Rs. 5,000.00, already spent Rs. 1,300.00: you can add up to Rs. 3,700.00.']);
        $this->put("/expenses/{$id}", ['date' => '2027-01-05', 'category' => 'Hall rent', 'amount' => 4800])->assertSessionHasErrors('amount');
        $this->postJson('/api/v1/expenses', ['date' => '2027-02-01', 'category' => 'Hall rent', 'amount' => 1])->assertStatus(422); // no income in February yet

        $this->get('/expenses?month=2027-01')->assertOk()->assertSee('Rs. 1,300.00')->assertSee('Rs. 3,700.00')->assertSee('Hall rent')->assertSee('Printing &amp; tutes', false);
        $this->get('/expenses?month=2027-01&format=xlsx')->assertOk();

        // Reports: income 5,000 - expenses 1,300 = profit 3,700
        $this->get('/reports/income?month=2027-01')->assertOk()
            ->assertSee('Expenses')->assertSee('Rs. 1,300.00')->assertSee('Profit')->assertSee('Rs. 3,700.00');
        $this->get('/reports/daily-income?from=2027-01-01&to=2027-01-31')->assertOk()->assertSee('1,000.00')->assertSee('300.00');

        $this->delete("/expenses/{$id}")->assertRedirect();
        $this->get('/reports/income?month=2027-01')->assertSee('Profit')->assertSee('Rs. 4,700.00');
    }
}
