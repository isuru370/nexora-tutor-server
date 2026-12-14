<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 *   email_verifications.purpose   verify (check the email) | admin_login (2nd step for super admins)
 *   tutor_notices                 warnings / messages from Nexora to a tutor
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_verifications', function (Blueprint $table) {
            $table->string('purpose', 20)->default('verify')->after('email');
            $table->index(['user_id', 'purpose']);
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
    }

    public function down(): void
    {
        Schema::dropIfExists('tutor_notices');

        Schema::table('email_verifications', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'purpose']);
            $table->dropColumn('purpose');
        });
    }
};
