<?php

namespace Tests\Feature;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Proves the BelongsToTenant trait that every business model will use */
class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('test_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id');
            $table->string('body');
            $table->timestamps();
        });
    }

    public function test_each_teacher_sees_only_their_own_rows(): void
    {
        $a = Tenant::create(['name' => 'A']);
        $b = Tenant::create(['name' => 'B']);
        $context = app(TenantContext::class);

        $context->set($a);
        TestNote::create(['body' => 'from A']);

        $context->set($b);
        TestNote::create(['body' => 'from B']);
        $this->assertSame(['from B'], TestNote::pluck('body')->all());
        $this->assertNull(TestNote::where('body', 'from A')->first());

        $context->set($a);
        $this->assertSame(['from A'], TestNote::pluck('body')->all());
    }

    public function test_new_rows_get_the_current_tenant(): void
    {
        $a = Tenant::create(['name' => 'A']);
        app(TenantContext::class)->set($a);

        $this->assertSame($a->id, TestNote::create(['body' => 'x'])->tenant_id);
    }

    public function test_no_tenant_means_no_rows_and_no_writes(): void
    {
        $a = Tenant::create(['name' => 'A']);
        app(TenantContext::class)->set($a);
        TestNote::create(['body' => 'x']);

        app(TenantContext::class)->forget();
        $this->assertSame(0, TestNote::count());

        $this->expectException(\LogicException::class);
        TestNote::create(['body' => 'y']);
    }
}

class TestNote extends Model
{
    use BelongsToTenant;

    protected $table = 'test_notes';

    protected $fillable = ['body'];
}
