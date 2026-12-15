<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function tutor(string $mobile, string $name): User
    {
        $tenant = Tenant::create(['name' => $name]);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => $name])->fresh();
    }

    /** A class, a student in it, attendance and a paid month */
    private function withData(User $teacher): void
    {
        Sanctum::actingAs($teacher);
        $class = $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths', 'grade' => '11',
            'categories' => [[
                'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => now()->format('Y-m'), 'end_month' => now()->format('Y-m'),
                'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 2000]],
            ]],
        ])->assertCreated()->json('data.categories.0');
        $student = DB::table('students')->insertGetId([
            'tenant_id' => $teacher->tenant_id, 'client_uuid' => (string) Str::uuid(), 'card_number' => 'ST'.$teacher->id,
            'initial_name' => 'K. Perera', 'gender' => 'male', 'guardian_mobile' => '94771111111', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $enrollment = $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student,
            'class_category_id' => $class['id'], 'fee_option_id' => $class['fee_options'][0]['id'],
        ])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/receipts/class-fees', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student,
            'items' => [['enrollment_id' => $enrollment, 'month' => now()->format('Y-m')]],
        ])->assertCreated();
    }

    public function test_public_privacy_and_delete_pages(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Privacy policy')->assertSee('NexoraIT')->assertSee('Camera');
        $this->get('/delete-account')->assertOk()->assertSee('Delete my account')->assertSee('30 days');
    }

    public function test_tutor_asks_from_the_app_and_can_cancel(): void
    {
        $teacher = $this->tutor('94771234567', 'Saman Sir Maths');
        Sanctum::actingAs($teacher);

        $this->postJson('/api/v1/me/delete-account', ['reason' => 'Stopped classes'])->assertOk()
            ->assertJsonPath('tenant.deletion_requested_at', fn ($v) => $v !== null);
        $this->assertSame('Stopped classes', $teacher->tenant->fresh()->deletion_reason);

        $this->postJson('/api/v1/me/delete-account/cancel')->assertOk()->assertJsonPath('tenant.deletion_requested_at', null);
    }

    public function test_web_request_needs_delete_typed(): void
    {
        $teacher = $this->tutor('94771234567', 'Saman Sir Maths');
        $this->actingAs($teacher);
        $this->get('/profile')->assertOk()->assertSee('Delete my account');

        $this->post('/profile/delete-account', ['confirm' => 'yes'])->assertSessionHasErrors('confirm');
        $this->post('/profile/delete-account', ['confirm' => 'DELETE'])->assertSessionHasNoErrors();
        $this->assertNotNull($teacher->tenant->fresh()->deletion_requested_at);
        $this->app['auth']->forgetGuards();
        $this->actingAs($teacher->fresh())->get('/profile')->assertSee('Cancel the request');
    }

    public function test_nexora_deletes_only_that_tutor_and_all_their_data(): void
    {
        $gone = $this->tutor('94771234567', 'Saman Sir Maths');
        $kept = $this->tutor('94779999999', 'Nimal Science');
        $this->withData($gone);
        $this->withData($kept);
        Sanctum::actingAs($gone);
        $this->postJson('/api/v1/me/delete-account')->assertOk();

        $admin = $this->tutor('94770000000', 'NexoraIT');
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->app['auth']->forgetGuards();
        $this->withSession([\App\Http\Middleware\EnsureSuperAdmin::SESSION_KEY => $admin->id]);
        $this->actingAs($admin->fresh());

        $this->get('/admin')->assertOk()->assertSee('Delete requested');
        $this->post("/admin/tutors/{$gone->tenant_id}/purge", ['confirm' => '0771111111'])->assertSessionHasErrors('confirm');
        $this->post("/admin/tutors/{$gone->tenant_id}/purge", ['confirm' => '077 123 4567'])->assertRedirect('/admin');

        $this->assertDatabaseMissing('tenants', ['id' => $gone->tenant_id]);
        $this->assertDatabaseMissing('users', ['id' => $gone->id]);
        foreach (['students', 'tutor_classes', 'class_categories', 'class_sessions', 'enrollments', 'receipts', 'receipt_items'] as $table) {
            $this->assertSame(0, DB::table($table)->where('tenant_id', $gone->tenant_id)->count(), $table);
            $this->assertGreaterThan(0, DB::table($table)->where('tenant_id', $kept->tenant_id)->count(), $table.' (other tutor)');
        }
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $gone->id)->count());
    }
}
