<?php

namespace Tests\Feature;

use App\Models\CategoryType;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CategoryTypeTest extends TestCase
{
    use RefreshDatabase;

    private function teacher(string $mobile = '94771234567'): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);
        // Approved tutor with a finished profile
        $tenant->forceFill(['status' => 'approved', 'profile_completed_at' => now()])->save();
        // Same as a real sign-up (LoginService)
        CategoryType::makeDefaultsFor($tenant);

        return User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => 'Saman'])->fresh();
    }

    public function test_a_teacher_starts_with_the_three_defaults(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->getJson('/api/v1/category-types')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.name', 'Theory')
            ->assertJsonPath('data.2.name', 'Paper class');
    }

    public function test_a_new_teacher_from_otp_login_gets_the_defaults(): void
    {
        $this->postJson('/api/v1/auth/otp/request', ['mobile' => '0771234567']);
        $token = $this->postJson('/api/v1/auth/otp/verify', ['mobile' => '0771234567', 'code' => $this->sms->lastCode()])
            ->json('token');

        $this->assertSame(3, CategoryType::query()->withoutGlobalScope('tenant')->count());
        // Not approved yet: classes, categories ... are closed
        $this->withToken($token)->getJson('/api/v1/category-types')->assertForbidden()->assertJsonPath('stage', 'register');
    }

    public function test_add_and_remove_my_own_category(): void
    {
        Sanctum::actingAs($this->teacher());

        $id = $this->postJson('/api/v1/category-types', ['name' => 'Group class'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Group class')
            ->json('data.id');

        // Same name again (any case) is the same row
        $this->postJson('/api/v1/category-types', ['name' => 'group CLASS'])
            ->assertOk()
            ->assertJsonPath('data.id', $id);

        $this->getJson('/api/v1/category-types')->assertJsonCount(4, 'data');

        $this->deleteJson("/api/v1/category-types/{$id}")->assertOk();
        $this->getJson('/api/v1/category-types')->assertJsonCount(3, 'data');
    }

    public function test_a_new_name_in_a_class_is_added_to_the_list(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->postJson('/api/v1/classes', [
            'name' => 'Grade 10 Science',
            'categories' => [[
                'name' => 'Individual',
                'fee_type' => 'weekly',
                'start_month' => '2027-01',
                'end_month' => '2027-01',
                'schedules' => [['day_of_week' => 1, 'start_time' => '15:00', 'end_time' => '16:00']],
                'fee_options' => [['name' => 'Normal', 'amount' => 1500]],
            ]],
        ])->assertCreated()->assertJsonPath('data.categories.0.name', 'Individual');

        $names = collect($this->getJson('/api/v1/category-types')->json('data'))->pluck('name');
        $this->assertContains('Individual', $names);
    }

    public function test_each_teacher_has_their_own_list(): void
    {
        Sanctum::actingAs($this->teacher());
        $this->postJson('/api/v1/category-types', ['name' => 'Only mine'])->assertCreated();
        $mine = $this->postJson('/api/v1/category-types', ['name' => 'Only mine'])->json('data.id');

        Sanctum::actingAs($this->teacher('94779999999'));
        $names = collect($this->getJson('/api/v1/category-types')->json('data'))->pluck('name');

        $this->assertNotContains('Only mine', $names);
        $this->deleteJson("/api/v1/category-types/{$mine}")->assertNotFound();
    }
}
