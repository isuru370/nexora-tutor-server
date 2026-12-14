<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tutor sign-up: profile, Nexora approval, email check, SMS sender name.
 *
 *   tenants              status (pending -> approved), address, town,
 *                        subjects / grades taught, SMS sender name request
 *   users                email (+ verified), WhatsApp
 *   images               profile photo and class logo (in MySQL, not files)
 *   email_verifications  6-digit email codes (hashed)
 *   platform_settings    prices set by Nexora (SMS, sender ID ...)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            // pending -> approved | rejected   (suspended later by Nexora)
            $table->string('status', 15)->default('pending')->after('plan');
            $table->timestamp('approved_at')->nullable()->after('status');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->string('status_note', 255)->nullable()->after('approved_by');

            $table->string('address', 255)->nullable()->after('subject');
            $table->string('town', 100)->nullable()->after('address');
            $table->json('profile_subjects')->nullable()->after('town');   // ["Maths", "Science"]
            $table->json('profile_grades')->nullable()->after('profile_subjects'); // ["10", "11"]
            $table->timestamp('profile_completed_at')->nullable()->after('profile_grades');

            // SMS sender name (e.g. SamanMaths): none | requested | approved | rejected
            $table->string('sms_sender_name', 11)->nullable()->after('sms_balance');
            $table->string('sms_sender_status', 15)->default('none')->after('sms_sender_name');
            $table->timestamp('sms_sender_requested_at')->nullable()->after('sms_sender_status');

            $table->index('status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('email_verified_at')->nullable()->after('email');
            $table->string('whatsapp', 15)->nullable()->after('email_verified_at');
        });

        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('kind', 20);                    // user_photo | logo
            $table->unsignedBigInteger('owner_id');        // users.id or tenants.id
            $table->string('mime', 30);
            $table->unsignedInteger('size');
            $table->longText('data');                      // base64
            $table->timestamps();

            $table->unique(['kind', 'owner_id']);
            $table->index('tenant_id');
        });

        Schema::create('email_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email', 150);
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Tutors who were already using the app keep working
        DB::table('tenants')->whereNotNull('name')->update([
            'status' => 'approved',
            'approved_at' => now(),
            'profile_completed_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('email_verifications');
        Schema::dropIfExists('images');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_verified_at', 'whatsapp']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn([
                'status', 'approved_at', 'status_note', 'address', 'town',
                'profile_subjects', 'profile_grades', 'profile_completed_at',
                'sms_sender_name', 'sms_sender_status', 'sms_sender_requested_at',
            ]);
        });
    }
};
