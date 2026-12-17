<?php

namespace Tests\Feature;

use App\Models\ClassSession;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClassUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-14 10:00:00');   // a Thursday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_edit_name_days_fees_and_categories(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $class = $this->makeClass();
        [$theory, $revision] = $class['categories'];
        $student = $this->student($teacher);
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student,
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][0]['id'],
        ])->assertCreated();

        $body = [
            'name' => 'Grade 11 Maths (2027)',
            'grade' => '11',
            'subject' => 'Maths',
            'categories' => [
                [
                    // Saturday 8:00 -> Sunday 9:00, one more month, Rs. 2000 -> 2500, discount removed
                    'id' => $theory['id'], 'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-04',
                    'schedules' => [['id' => $theory['schedules'][0]['id'], 'day_of_week' => 7, 'start_time' => '09:00', 'end_time' => '11:00', 'hall' => 'Hall B']],
                    'fee_options' => [['id' => $theory['fee_options'][0]['id'], 'name' => 'Normal', 'amount' => 2500, 'is_default' => true]],
                ],
                // Revision left out (hidden); a new Paper class
                [
                    'name' => 'Paper class', 'fee_type' => 'monthly', 'start_month' => '2027-02', 'end_month' => '2027-03',
                    'schedules' => [['day_of_week' => 3, 'start_time' => '16:00', 'end_time' => '18:00']],
                    'fee_options' => [['name' => 'Normal', 'amount' => 1500]],
                ],
            ],
        ];
        $res = $this->putJson("/api/v1/classes/{$class['id']}", $body)->assertOk()
            ->assertJsonPath('data.name', 'Grade 11 Maths (2027)')
            ->assertJsonCount(2, 'data.categories')
            ->assertJsonPath('data.categories.0.schedules.0.day_of_week', 7)
            ->assertJsonPath('data.categories.0.schedules.0.hall', 'Hall B')
            ->assertJsonPath('data.categories.0.fee_options.0.amount', fn ($v) => (float) $v === 2500.0)
            ->assertJsonCount(1, 'data.categories.0.fee_options')
            ->assertJsonPath('data.categories.1.name', 'Paper class')
            ->json('data');
        // Theory: days already held stay Saturdays, from today Sundays up to April
        $days = ClassSession::withoutGlobalScopes()->where('class_category_id', $theory['id'])->orderBy('date')->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10));
        $this->assertSame(['2027-01-02', '2027-01-09'], $days->filter(fn ($d) => $d < '2027-01-14')->values()->all());
        $future = $days->filter(fn ($d) => $d >= '2027-01-14')->values();
        $this->assertSame('2027-01-17', $future->first());
        $this->assertSame('2027-04-25', $future->last());
        $this->assertTrue($future->every(fn ($d) => Carbon::parse($d)->dayOfWeekIso === 7));
        $this->assertStringStartsWith('09:00', (string) ClassSession::withoutGlobalScopes()->where('class_category_id', $theory['id'])->where('date', '2027-01-17')->value('start_time'));

        // The student pays the new fee
        $this->getJson("/api/v1/students/{$student}/fees")->assertOk()
            ->assertJsonPath('data.0.amount', fn ($v) => (float) $v === 2500.0);

        // Revision: hidden, its coming days gone, held ones stay, no new students
        $this->assertSame(0, ClassSession::withoutGlobalScopes()->where('class_category_id', $revision['id'])->where('date', '>=', '2027-01-14')->count());
        $this->assertSame(2, ClassSession::withoutGlobalScopes()->where('class_category_id', $revision['id'])->where('date', '<', '2027-01-14')->count());
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $student, 'class_category_id' => $revision['id'], 'free_card' => true,
        ])->assertStatus(422)->assertJsonValidationErrors('class_category_id');

        // Paper: its days were made
        $this->assertSame(9, ClassSession::withoutGlobalScopes()->where('class_category_id', $res['categories'][1]['id'])->count()); // 9 Wednesdays in Feb-Mar

        // Sending the same again changes nothing
        $count = ClassSession::withoutGlobalScopes()->count();
        $body['categories'][1]['id'] = $res['categories'][1]['id'];
        $body['categories'][1]['schedules'][0]['id'] = $res['categories'][1]['schedules'][0]['id'];
        $body['categories'][1]['fee_options'][0]['id'] = $res['categories'][1]['fee_options'][0]['id'];
        $this->putJson("/api/v1/classes/{$class['id']}", $body)->assertOk();
        $this->assertSame($count, ClassSession::withoutGlobalScopes()->count());
    }

    public function test_what_cannot_change(): void
    {
        $teacher = $this->teacher();
        Sanctum::actingAs($teacher);
        $class = $this->makeClass();
        $theory = $class['categories'][0];
        $this->postJson('/api/v1/enrollments', [
            'client_uuid' => (string) Str::uuid(), 'student_id' => $this->student($teacher),
            'class_category_id' => $theory['id'], 'fee_option_id' => $theory['fee_options'][1]['id'],
        ])->assertCreated();

        $category = fn (array $changes) => array_merge([
            'id' => $theory['id'], 'name' => 'Theory', 'fee_type' => 'monthly', 'start_month' => '2027-01', 'end_month' => '2027-03',
            'schedules' => [['id' => $theory['schedules'][0]['id'], 'day_of_week' => 6, 'start_time' => '08:00', 'end_time' => '10:00']],
            'fee_options' => [
                ['id' => $theory['fee_options'][0]['id'], 'name' => 'Normal', 'amount' => 2000],
                ['id' => $theory['fee_options'][1]['id'], 'name' => '50% discount', 'amount' => 1000],
            ],
        ], $changes);
        $put = fn (array $cat) => $this->putJson("/api/v1/classes/{$class['id']}", ['name' => 'Grade 11 Maths', 'categories' => [$cat]]);

        // A fee a student pays cannot be removed
        $put($category(['fee_options' => [['id' => $theory['fee_options'][0]['id'], 'name' => 'Normal', 'amount' => 2000]]]))
            ->assertStatus(422)->assertJsonValidationErrors('categories.0.fee_options');

        // Monthly -> per day: not with students
        $put($category(['fee_type' => 'weekly']))->assertStatus(422)->assertJsonValidationErrors('categories.0.fee_type');

        // Another class's ids
        $put($category(['id' => 999999]))->assertStatus(422);

        // Nothing changed
        $this->getJson("/api/v1/classes/{$class['id']}")->assertJsonCount(2, 'data.categories');

        // Another tutor's class
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->teacher('94775555555'));
        $put($category([]))->assertNotFound();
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
                    'fee_options' => [['name' => 'Normal', 'amount' => 2500]],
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

    private function student(User $teacher): int
    {
        return DB::table('students')->insertGetId([
            'tenant_id' => $teacher->tenant_id, 'card_number' => 'ST001', 'initial_name' => 'S. Perera',
            'gender' => 'male', 'guardian_mobile' => '94771111111', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
