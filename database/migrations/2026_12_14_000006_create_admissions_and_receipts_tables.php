<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admissions and payments.
 *
 *   admissions      the tutor's own admission items: "Admission fee 500", "Card fee 200"
 *   receipts        one per payment: RCE-00001 ... (own series for each tutor)
 *                   offline_receipt_no: OFF-A7K2-0001 when the phone had no internet
 *                   cancelled_*: kept in the DB, left out of income
 *   receipt_items   what was paid on the receipt (admission now, class fees later)
 *                   item_key finds duplicates: "admission:3", "class:5:2026-12"
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('amount', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->uuid('client_uuid');                                   // same request twice = one receipt
            $table->unsignedInteger('sequence');
            $table->string('receipt_no', 20);                              // RCE-00001
            $table->string('offline_receipt_no', 30)->nullable();          // OFF-A7K2-0001
            $table->decimal('total', 10, 2);
            $table->timestamp('paid_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'receipt_no']);
            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'paid_at']);
            $table->index(['tenant_id', 'offline_receipt_no']);
        });

        Schema::create('receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('receipt_id')->constrained('receipts')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('kind', 20);                                    // admission | class_fee
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->string('item_key', 50);
            $table->string('description', 150);
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            $table->index(['tenant_id', 'student_id', 'item_key']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedInteger('last_receipt_number')->default(0)->after('last_card_number');
            $table->boolean('print_receipts')->default(false)->after('last_receipt_number');
            $table->boolean('sms_receipts')->default(false)->after('print_receipts');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['last_receipt_number', 'print_receipts', 'sms_receipts']);
        });

        Schema::dropIfExists('receipt_items');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('admissions');
    }
};
