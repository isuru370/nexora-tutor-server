<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SMS credits of a tutor (tenants.sms_balance = SMS left):
     *   sms_topups  bank receipts for SMS (Nexora approves -> SMS added)
     *   sms_ledger  every + (top-up) and - (an SMS sent), with the balance after
     */
    public function up(): void
    {
        Schema::create('sms_topups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->decimal('amount', 10, 2);                    // Rs. paid
            $table->decimal('rate', 6, 2);                       // Rs. for one SMS when paid
            $table->unsignedInteger('sms');                      // SMS added: floor(amount / rate)
            $table->string('receipt_mime', 50);
            $table->longText('receipt');                         // base64
            $table->unsignedInteger('receipt_bytes');
            $table->string('status', 10)->default('pending');    // pending | approved | rejected
            $table->string('note', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('sms_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('type', 10);                          // topup | send | refund | adjust
            $table->integer('sms');                              // + added / - used
            $table->unsignedInteger('balance');                  // SMS left after this
            $table->string('what', 20)->nullable();              // receipt | attendance | schedule
            $table->string('reference', 40)->nullable();         // receipt no, top-up id
            $table->decimal('rate', 6, 2)->nullable();           // Rs. the tutor pays for one SMS
            $table->decimal('cost', 6, 2)->nullable();           // Rs. Nexora pays for one SMS
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_ledger');
        Schema::dropIfExists('sms_topups');
    }
};
