<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Photos / logos, email codes, Nexora settings, messages to tutors, SMS sender payments */
return new class extends Migration
{
    public function up(): void
    {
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
            $table->string('purpose', 20)->default('verify');   // verify | admin_login
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'purpose']);
        });

        Schema::create('platform_settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('tutor_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('level', 10)->default('warning');      // warning | info
            $table->string('message', 500);
            $table->boolean('sms_sent')->default(false);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'read_at']);
        });

        Schema::create('sms_sender_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('sender_name', 11);
            $table->decimal('amount', 10, 2);
            $table->string('receipt_mime', 50);                 // image/jpeg | application/pdf
            $table->longText('receipt');                        // base64
            $table->unsignedInteger('receipt_bytes');
            $table->string('status', 10)->default('pending');   // pending | approved | rejected
            $table->string('note', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_sender_payments');
        Schema::dropIfExists('tutor_notices');
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('email_verifications');
        Schema::dropIfExists('images');
    }
};
