<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SMS sender ID: the tutor pays by bank and uploads the receipt.
 * The receipt (photo or PDF) is kept in the database, not in files.
 *
 *   tenants.sms_sender_status   none -> payment (accepted, send the receipt)
 *                               -> requested (receipt sent, Nexora checks)
 *                               -> approved | rejected
 *   tenants.sms_sender_note     why the receipt / name was not accepted
 */
return new class extends Migration
{
    public function up(): void
    {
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

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('sms_sender_note', 255)->nullable()->after('sms_sender_requested_at');
        });

        // New one-time price
        DB::table('platform_settings')->where('key', 'sender_id_fee')->where('value', '5000')->update(['value' => '4800']);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('sms_sender_note');
        });

        Schema::dropIfExists('sms_sender_payments');
    }
};
