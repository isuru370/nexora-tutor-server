<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EnrollmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_a_student_to_theory_then_revision(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $class = $this->makeClass();
        [$theory, $revision] = $class['categories'];
        $studentId = $this->student($teacher);

        // Theory, Normal fee
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => $uuid = (string) Str::uuid(),
            'student_id' => $studentId,
            'class_category_id' => $theory['id'],
            'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertCreated()
            ->assertJsonPath('data.class_name', 'Grade 11 Maths')
            ->assertJsonPath('data.category_name', 'Theory')
            ->assertJsonPath('data.fee_option_name', 'Normal')
            ->assertJsonPath('data.amount', fn ($v) => (float) $v === 2000.0)
            ->assertJsonPath('data.free_card', false);

        // The phone sent it twice: one row
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => $uuid, 'student_id' => $studentId, 'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertOk();

        // Theory again (new request): not allowed
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId, 'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][1]['id'],
        ])->assertStatus(422)->assertJsonValidationErrors('class_category_id');

        // A Theory fee option cannot be used for Revision
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId, 'class_category_id' => $revision['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertStatus(422)->assertJsonValidationErrors('fee_option_id');

        // Revision with a free card: no fee option needed
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $studentId, 'class_category_id' => $revision['id'], 'free_card' => true,
        ])->assertCreated()
            ->assertJsonPath('data.free_card', true)
            ->assertJsonPath('data.fee_option_id', null)
            ->assertJsonPath('data.amount', fn ($v) => (float) $v === 0.0);

        $this->getJson("/api/v1/students/{$studentId}/enrollments")->assertJsonCount(2, 'data');

        // The whole list for offline attendance
        $this->getJson('/api/v1/enrollments')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.student_id', $studentId);
    }

    public function test_offline_student_by_phone_id_and_other_tutors_classes(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $class = $this->makeClass();
        $theory = $class['categories'][0];
        $studentUuid = (string) Str::uuid();
        $this->student($teacher, $studentUuid);

        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_client_uuid' => $studentUuid,
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][1]['id'],
        ])->assertCreated()->assertJsonPath('data.fee_option_name', '50% discount');

        // Another tutor cannot use this class
        $other = $this->teacher('94775555555');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->student($other, null, 'KM001'),
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertNotFound();
    }

    private function makeClass(): array
    {
        return $this->postJson('/api/v1/classes', [
            'name' => 'Grade 11 Maths',
            'grade' => '11',
            'subject' => 'Maths',
            'categories' => [
                [
                    'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-03',
                    'schedules' => [['day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
                    'fee_options' => [['name' => 'Normal', 'amount' => 2000], ['name' => '50% discount', 'amount' => 1000]],
                ],
                [
                    'name' => 'Revision', 'fee_type' => 'weekly', 'start_month' => '2027-01', 'end_month' => '2027-01',
                    'schedules' => [['day_of_week' => 7, 'start_time' => '14:00', 'end_time' => '16:00']],
                    'fee_options' => [['name' => 'Normal', 'amount' => 2500], ['name' => 'With theory', 'amount' => 1800]],
                ],
            ],
        ])->assertCreated()->json('data');
    }

    private function teacher(string $mobile = '94771234567'): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();

        return User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => 'Saman'])->fresh();
    }

    private function student(User $teacher, ?string $clientUuid = null, string $card = 'ST001'): int
    {
        return DB::table('students')->insertGetId([
            'tenant_id' => $teacher->tenant_id, 'client_uuid' => $clientUuid, 'card_number' => $card, 'initial_name' => 'S. Perera',
            'gender' => 'male', 'guardian_mobile' => '94771111111', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
