<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One tenant = one tutor's business (their classes, students, fees)
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->nullable();              // "Saman Sir Maths"
            $table->string('subject', 100)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('town', 100)->nullable();
            $table->json('profile_subjects')->nullable();         // ["Maths", "Science"]
            $table->json('profile_grades')->nullable();           // ["10", "11"]
            $table->timestamp('profile_completed_at')->nullable();
            $table->timestamp('profile_updated_at')->nullable();

            // Nexora approval: pending -> approved | rejected | suspended
            $table->string('plan', 30)->default('standard');
            $table->string('status', 15)->default('pending');
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();   // users.id (key added below)
            $table->string('status_note', 255)->nullable();

            // ID cards and receipt numbers
            $table->string('card_prefix', 10)->nullable()->unique();
            $table->unsignedInteger('last_card_number')->default(0);
            $table->unsignedInteger('last_receipt_number')->default(0);

            // SMS sender name (e.g. SamanMaths): none | payment | requested | approved | rejected
            $table->unsignedInteger('sms_balance')->default(0);
            $table->string('sms_sender_name', 11)->nullable();
            $table->string('sms_sender_status', 15)->default('none');
            $table->timestamp('sms_sender_requested_at')->nullable();
            $table->string('sms_sender_note', 255)->nullable();

            // Tutor settings
            $table->boolean('print_receipts')->default(false);
            $table->boolean('sms_receipts')->default(false);
            $table->boolean('sms_attendance')->default(false);
            $table->boolean('sms_schedule')->default(false);
            $table->boolean('sms_class_fee')->default(false);
            $table->unsignedSmallInteger('attendance_before_minutes')->default(60);
            $table->unsignedSmallInteger('attendance_after_minutes')->default(0);
            $table->boolean('attendance_no_time_limit')->default(false);
            $table->boolean('payment_no_attendance')->default(false);   // a month with no attendance is not unpaid
            $table->boolean('auto_inactive')->default(true);            // 60 days with no attendance -> inactive
            $table->json('settings')->nullable();

            // "Delete my account" (Google Play rule)
            $table->timestamp('deletion_requested_at')->nullable();
            $table->string('deletion_reason', 255)->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 150)->nullable();
            // 94XXXXXXXXX, one login per number across the whole platform
            $table->string('mobile', 15)->unique();
            $table->string('email', 150)->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('whatsapp', 15)->nullable();
            $table->string('role', 20)->default('owner');          // owner | assistant (later)
            $table->boolean('is_super_admin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('mobile_verified_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'role']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->foreign('approved_by')->references('id')->on('users')->nullOnDelete();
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
        Schema::table('tenants', fn (Blueprint $t) => $t->dropForeign(['approved_by']));
        Schema::dropIfExists('users');
        Schema::dropIfExists('tenants');
    }
};
