<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private int $studentId;

    private int $receiptId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'Asia/Colombo'));

        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $this->teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($this->teacher);

        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-03',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00', 'hall' => 'Hall A']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data');
        $theory = $class['categories'][0];

        $this->studentId = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'full_name' => 'Kasun Perera', 'school' => 'Royal College', 'gender' => 'male',
            'guardian_mobile' => '94771111111', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId,
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertCreated();

        $fee = $this->postJson('/api/v1/admissions', ['name' => 'Student Register Admission', 'amount' => 500])->json('data.id');
        $this->receiptId = $this->postJson('/api/v1/receipts/admissions', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->studentId, 'items' => [['admission_id' => $fee]],
        ])->assertCreated()->json('data.id');

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->teacher);
    }

    public function test_students_and_classes_excel_and_pdf(): void
    {
        $sheet = $this->sheet($this->get('/students/export?format=xlsx')->assertOk());
        foreach (['ST001', 'Kasun Perera', 'Royal College', 'Grade 11 Maths (Theory)', 'Paid · RCE-00001'] as $text) {
            $this->assertStringContainsString($text, $sheet);
        }
        $this->get('/students/export?format=pdf&grade=99')->assertOk()->assertSee('Students - Grade 99')->assertDontSee('Kasun Perera');
        $this->get('/students')->assertSee('/students/export?format=xlsx');

        $sheet = $this->sheet($this->get('/classes/export?format=xlsx')->assertOk());
        $this->assertStringContainsString('Sat 8:00 AM-10:00 AM (Hall A)', $sheet);
        $this->assertStringContainsString('Normal Rs. 2,000.00', $sheet);
        $this->get('/classes/export?format=pdf')->assertOk()->assertSee('Grade 11 Maths')->assertSee('Save as PDF');
    }

    public function test_schedule_list_pages_and_export(): void
    {
        // January: 5 Saturdays (2, 9, 16, 23, 30)
        $this->get('/schedule?view=list&month=2027-01')->assertOk()->assertSee('5 class days')->assertSee('Sat, 9 Jan');

        // Three months, 20 a page
        DB::table('class_sessions')->insert(collect(range(1, 25))->map(fn ($i) => [
            'tenant_id' => $this->teacher->tenant_id,
            'tutor_class_id' => DB::table('tutor_classes')->value('id'),
            'class_category_id' => DB::table('class_categories')->value('id'),
            'class_schedule_id' => null, 'date' => '2027-01-'.str_pad((string) min($i, 28), 2, '0', STR_PAD_LEFT),
            'start_time' => '15:00', 'end_time' => '16:00', 'status' => 'scheduled', 'is_extra' => true,
            'created_at' => now(), 'updated_at' => now(),
        ])->all());
        $this->get('/schedule?view=list&month=2027-01')->assertSee('30 class days')->assertSee('page=2');
        $this->get('/schedule?view=list&month=2027-01&page=2')->assertOk();

        $sheet = $this->sheet($this->get('/schedule/export?month=2027-01&format=xlsx')->assertOk());
        $this->assertStringContainsString('Scheduled', $sheet);
        $this->get('/schedule/export?month=2027-02&format=pdf')->assertOk()->assertSee('Schedule - February 2027');
    }

    public function test_receipts_page_totals_cancel_and_export(): void
    {
        $this->get('/receipts')->assertOk()
            ->assertSee('RCE-00001')->assertSee('K. Perera')->assertSee('Total received')->assertSee('Rs. 500.00');

        // Cancel needs a reason
        $this->from('/receipts')->post("/receipts/{$this->receiptId}/cancel", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->from('/receipts')->post("/receipts/{$this->receiptId}/cancel", ['reason' => 'Wrong student'])
            ->assertRedirect('/receipts')->assertSessionHas('status', 'RCE-00001 cancelled. It is not counted as income.');

        $this->get('/receipts')->assertSee('Cancelled: Wrong student')->assertSee('Rs. 0.00')->assertSee('1 cancelled');
        $this->get('/receipts?status=valid')->assertSee('No receipts');
        $this->get('/receipts?month=2026-12')->assertSee('No receipts');

        $sheet = $this->sheet($this->get('/receipts/export?format=xlsx')->assertOk());
        $this->assertStringContainsString('Cancelled: Wrong student', $sheet);
        $this->get('/receipts/export?format=pdf&type=admission')->assertOk()->assertSee('Receipts - January 2027 - Admission');

        // Twice: refused
        $this->from('/receipts')->post("/receipts/{$this->receiptId}/cancel", ['reason' => 'Again'])->assertSessionHasErrors('reason');
    }

    private function sheet(TestResponse $response): string
    {
        $zip = new \ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        return html_entity_decode($xml, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
