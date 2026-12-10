<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One tenant = one teacher's business (their classes, students, fees).
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->nullable();      // "Saman Sir Maths" (set on onboarding)
            $table->string('subject', 100)->nullable();
            $table->string('plan', 30)->default('trial');
            $table->date('trial_ends_at')->nullable();
            $table->unsignedInteger('sms_balance')->default(0);
            $table->json('settings')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 150)->nullable();
            // 94XXXXXXXXX, one login per number across the whole platform
            $table->string('mobile', 15)->unique();
            $table->string('email', 150)->nullable();
            $table->string('role', 20)->default('owner'); // owner | assistant (later)
            $table->boolean('is_active')->default(true);
            $table->timestamp('mobile_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'role']);
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('tenants');
    }
};
