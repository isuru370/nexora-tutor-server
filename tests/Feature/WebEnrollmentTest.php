<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_a_student_to_a_class_from_the_web(): void
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [
                [
                    'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-12',
                    'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                    'fee_options' => [['name' => 'Normal', 'amount' => 2000], ['name' => '50% discount', 'amount' => 1000]],
                ],
                [
                    'name' => 'Revision', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-12',
                    'schedules' => [['day_of_week' => 7, 'start_time' => '08:00', 'end_time' => '10:00']],
                    'fee_options' => [['name' => 'Normal', 'amount' => 1500]],
                ],
            ],
        ])->assertCreated()->json('data');
        [$theory, $revision] = $class['categories'];

        $studentId = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        $this->get("/students/{$studentId}")->assertSee("/students/{$studentId}/classes");
        $this->get("/students/{$studentId}/classes")->assertOk()
            ->assertSee('K. Perera')
            ->assertSee('Grade 11 Maths')
            ->assertSee('Not in a class yet');

        // Theory with the discount
        $this->post("/students/{$studentId}/classes", [
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][1]['id'], 'free_card' => '0',
        ])->assertRedirect("/students/{$studentId}/classes")
            ->assertSessionHas('status', 'K. Perera added to Grade 11 Maths · Theory.');

        // Revision with a free card
        $this->post("/students/{$studentId}/classes", ['class_category_id' => $revision['id'], 'free_card' => '1'])->assertRedirect();

        $this->assertDatabaseHas('enrollments', ['student_id' => $studentId, 'class_category_id' => $theory['id'], 'free_card' => false]);
        $this->assertDatabaseHas('enrollments', ['student_id' => $studentId, 'class_category_id' => $revision['id'], 'free_card' => true, 'fee_option_id' => null]);

        $this->get("/students/{$studentId}/classes")->assertSee('Free card')->assertSee('50% discount')->assertSee('Rs. 1,000.00');

        // Twice: refused. No fee option: refused.
        $this->from("/students/{$studentId}/classes")->post("/students/{$studentId}/classes", [
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertSessionHasErrors('class_category_id');
        DB::table('enrollments')->where('class_category_id', $revision['id'])->delete();
        $this->from("/students/{$studentId}/classes")->post("/students/{$studentId}/classes", [
            'class_category_id' => $revision['id'], 'free_card' => '0',
        ])->assertSessionHasErrors('fee_option_id');
    }

    public function test_add_a_student_from_the_class_page(): void
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        $teacher = User::create(['tenant_id' => $tenant->id, 'mobile' => '94771234567', 'name' => 'Saman'])->fresh();
        Sanctum::actingAs($teacher);

        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11', 'subject' => 'Maths',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-12',
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data');
        $theory = $class['categories'][0];

        $studentId = DB::table('students')->insertGetId([
            'tenant_id' => $tenant->id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST001',
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher);

        $this->get("/classes/{$class['id']}")->assertOk()->assertSee('Add student')->assertSee('No students yet.');

        // Find by name, card or a scanned QR
        $this->getJson('/students/find?q=pere')->assertJsonPath('data.0.card', 'ST001')->assertJsonPath('data.0.joined', []);
        $this->getJson('/students/find?q='.urlencode('{"name":"nexora_tutor","qr_code":"ST001"}'))->assertJsonPath('data.0.id', $studentId);
        $this->getJson('/students/find?q=x')->assertJsonCount(0, 'data');

        $this->from("/classes/{$class['id']}")->post("/students/{$studentId}/classes", [
            'back' => 'class', 'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'], 'free_card' => '0',
        ])->assertRedirect("/classes/{$class['id']}")->assertSessionHas('status', 'K. Perera added to Theory.');

        $this->get("/classes/{$class['id']}")->assertSee('K. Perera')->assertSee('ST001');
        $this->getJson('/students/find?q=ST001')->assertJsonPath('data.0.joined', [$theory['id']]);

        // Sidebar page
        $this->get('/add-to-class')->assertOk()->assertSee('Find the student')->assertSee('Grade 11 Maths');
        DB::table('enrollments')->delete();
        $this->from('/add-to-class')->post("/students/{$studentId}/classes", [
            'back' => 'quick', 'class_category_id' => $theory['id'], 'free_card' => '1',
        ])->assertRedirect('/add-to-class')->assertSessionHas('status', 'K. Perera added to Grade 11 Maths · Theory.');

        // Twice: the error shows on the class page
        $this->from("/classes/{$class['id']}")->post("/students/{$studentId}/classes", [
            'back' => 'class', 'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertRedirect("/classes/{$class['id']}")->assertSessionHasErrors('class_category_id');
    }
}
