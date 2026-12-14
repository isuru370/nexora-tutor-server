<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_tutor_with_classes_students_attendance_and_payments(): void
    {
        // A short demo (6 weeks) so the test is quick
        $this->travelTo(CarbonImmutable::parse('2026-05-15 12:00', 'Asia/Colombo'));

        $this->artisan('nexora:demo', ['mobile' => '0779998887', '--from' => '2026-04'])->assertSuccessful();

        $owner = User::query()->where('mobile', '94779998887')->firstOrFail();
        $tenant = $owner->tenant;
        $scope = fn ($q) => $q->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

        $this->assertSame('Success Academy', $tenant->name);
        $this->assertSame(10, \App\Models\TutorClass::query()->tap($scope)->count());
        $this->assertSame(50, Student::query()->tap($scope)->count());
        $this->assertGreaterThan(50, Enrollment::query()->tap($scope)->count());
        $this->assertGreaterThan(100, Attendance::query()->tap($scope)->count());
        $this->assertGreaterThan(40, Receipt::query()->tap($scope)->count());
        $this->assertSame(3, Receipt::query()->tap($scope)->whereNotNull('cancelled_at')->count());
        $this->assertGreaterThan(0, ClassSession::query()->tap($scope)->where('status', 'completed')->count());

        // Same number again: refused
        $this->artisan('nexora:demo', ['mobile' => '0779998887'])->assertFailed();

        // The tutor's pages open with the data
        $this->travelTo(CarbonImmutable::parse('2026-05-15 12:00', 'Asia/Colombo'));
        $this->actingAs($owner);
        $this->get('/dashboard')->assertOk();
        $this->get('/reports/income?month=2026-04')->assertOk()->assertSee('Profit');
        $this->get('/reports/daily-attendance?from=2026-04-01&to=2026-05-15')->assertOk();
    }
}
