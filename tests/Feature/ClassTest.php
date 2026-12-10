<?php

namespace Tests\Feature;

use App\Models\ClassSchedule;
use App\Models\ClassSession;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\TutorClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClassTest extends TestCase
{
    use RefreshDatabase;

    private function teacher(string $mobile = '94771234567'): User
    {
        $tenant = Tenant::create(['name' => 'Saman Sir Maths']);

        // fresh(): load DB defaults such as is_active
        return User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => 'Saman'])->fresh();
    }

    private function payload(array $override = []): array
    {
        return array_replace_recursive([
            'name' => 'Grade 11 Maths',
            'grade' => '11',
            'subject' => 'Maths',
            'categories' => [
                [
                    'name' => 'Theory',
                    'fee_type' => 'monthly',
                    'day_of_week' => 6,           // Saturday
                    'start_time' => '08:00',
                    'end_time' => '10:00',
                    'start_month' => '2027-01',
                    'end_month' => '2027-03',
                    'hall' => null,
                    'fee_options' => [
                        ['name' => 'Normal', 'amount' => 2000],
                        ['name' => '50% discount', 'amount' => 1000],
                        ['name' => 'Special', 'amount' => 500],
                    ],
                ],
                [
                    'name' => 'Revision',
                    'fee_type' => 'weekly',
                    'day_of_week' => 7,           // Sunday
                    'start_time' => '14:00',
                    'end_time' => '16:00',
                    'start_month' => '2027-01',
                    'end_month' => '2027-01',
                    'hall' => 'Hall A',
                    'fee_options' => [
                        ['name' => 'Normal', 'amount' => 2500],
                        ['name' => 'With theory', 'amount' => 1800],
                    ],
                ],
            ],
        ], $override);
    }

    public function test_a_whole_class_is_made_in_one_request(): void
    {
        Sanctum::actingAs($this->teacher());

        $response = $this->postJson('/api/v1/classes', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Grade 11 Maths')
            ->assertJsonPath('data.categories.0.name', 'Theory')
            ->assertJsonPath('data.categories.0.start_month', '2027-01')
            ->assertJsonPath('data.categories.0.start_time', '08:00')
            ->assertJsonPath('data.categories.0.fee_options.0.is_default', true)
            ->assertJsonPath('data.categories.0.fee_options.1.amount', 1000.0)
            ->assertJsonPath('data.categories.1.hall', 'Hall A')
            ->assertJsonPath('data.categories.1.fee_options.1.name', 'With theory');

        // Saturdays Jan-Mar 2027: 13, Sundays Jan 2027: 5
        $response->assertJsonPath('data.sessions_count', 18)
            ->assertJsonPath('data.grade', '11')
            ->assertJsonPath('data.subject', 'Maths')
            ->assertJsonPath('data.categories.0.day_of_week', 6)
            ->assertJsonCount(1, 'data.categories.0.schedules');
        $this->assertSame(13, ClassSession::query()->withoutGlobalScope('tenant')
            ->where('class_category_id', $response->json('data.categories.0.id'))->count());

        $first = ClassSession::query()->withoutGlobalScope('tenant')->orderBy('date')->first();
        $this->assertSame('2027-01-02', $first->date->toDateString());

        // Grade and subject are their own rows, reused by the next class
        $this->postJson('/api/v1/classes', $this->payload(['name' => 'Grade 11 Maths B']))->assertCreated();
        $this->assertSame(1, Grade::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(1, Subject::query()->withoutGlobalScope('tenant')->count());
        $this->assertSame(4, ClassSchedule::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_the_same_phone_request_twice_makes_one_class(): void
    {
        Sanctum::actingAs($this->teacher());
        $uuid = (string) Str::uuid();

        $this->postJson('/api/v1/classes', $this->payload(['client_uuid' => $uuid]))->assertCreated();
        $this->postJson('/api/v1/classes', $this->payload(['client_uuid' => $uuid]))->assertOk();

        $this->assertSame(1, TutorClass::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_it_checks_times_months_and_fees(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->postJson('/api/v1/classes', $this->payload([
            'categories' => [[
                'end_time' => '07:00',
                'end_month' => '2026-12',
                'fee_options' => [['amount' => -5]],
            ]],
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'categories.0.end_time',
            'categories.0.end_month',
            'categories.0.fee_options.0.amount',
        ]);

        $this->postJson('/api/v1/classes', ['name' => 'No categories'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('categories');

        $this->assertSame(0, TutorClass::query()->withoutGlobalScope('tenant')->count());
    }

    public function test_a_class_can_run_for_up_to_24_months(): void
    {
        Sanctum::actingAs($this->teacher());

        $this->postJson('/api/v1/classes', $this->payload([
            'categories' => [['start_month' => '2027-01', 'end_month' => '2029-01']],
        ]))->assertStatus(422)->assertJsonValidationErrors('categories.0.end_month');
    }

    public function test_the_list_shows_only_my_classes(): void
    {
        $me = $this->teacher();
        $other = $this->teacher('94779999999');

        Sanctum::actingAs($other);
        $otherId = $this->postJson('/api/v1/classes', $this->payload(['name' => 'Other teacher']))->json('data.id');

        Sanctum::actingAs($me);
        $this->postJson('/api/v1/classes', $this->payload())->assertCreated();

        $this->getJson('/api/v1/classes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Grade 11 Maths');

        $this->getJson("/api/v1/classes/{$otherId}")->assertNotFound();
        $this->deleteJson("/api/v1/classes/{$otherId}")->assertNotFound();
    }

    public function test_a_class_can_be_removed(): void
    {
        Sanctum::actingAs($this->teacher());
        $id = $this->postJson('/api/v1/classes', $this->payload())->json('data.id');

        $this->deleteJson("/api/v1/classes/{$id}")->assertOk();

        $this->getJson('/api/v1/classes')->assertJsonCount(0, 'data');
    }

    public function test_classes_need_login(): void
    {
        $this->getJson('/api/v1/classes')->assertUnauthorized();
    }
}
