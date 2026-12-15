<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Students in classes, attendance, admissions, receipts, card replacements, tutes, expenses */
return new class extends Migration
{
    public function up(): void
    {
        // A student in a class category, with the fee option (or a free card)
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('client_uuid');
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('tutor_class_id')->constrained('tutor_classes')->restrictOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->restrictOnDelete();
            $table->foreignId('fee_option_id')->nullable()->constrained('fee_options')->nullOnDelete();
            $table->boolean('free_card')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'client_uuid']);
            $table->unique(['tenant_id', 'student_id', 'class_category_id']);
            $table->index(['tenant_id', 'tutor_class_id']);
            $table->index(['tenant_id', 'class_category_id', 'is_active']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('client_uuid');
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('class_session_id')->constrained('class_sessions')->restrictOnDelete();
            $table->foreignId('tutor_class_id')->constrained('tutor_classes')->restrictOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->restrictOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->timestamp('marked_at');
            $table->string('method', 10)->default('qr');        // qr | manual
            $table->boolean('offline')->default(false);
            $table->string('sms_status', 10)->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'client_uuid']);
            $table->unique(['student_id', 'class_session_id']);
            $table->index(['tenant_id', 'class_session_id']);
            $table->index(['tenant_id', 'student_id', 'marked_at']);
            $table->index(['tenant_id', 'class_category_id', 'marked_at']);
        });

        // Admission fees the tutor sets (paid once per student) and card replace fees
        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->decimal('amount', 10, 2);
            $table->string('type', 20)->default('new_student');  // new_student | card_replace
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
            $table->string('payment_method', 20)->default('cash');         // cash | card | bank_transfer | online | cheque
            $table->string('reference_no', 60)->nullable();
            $table->timestamp('paid_at');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sms_status', 10)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'receipt_no']);
            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'paid_at']);
            $table->index(['tenant_id', 'offline_receipt_no']);
            $table->index(['tenant_id', 'student_id']);
        });

        Schema::create('receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('receipt_id')->constrained('receipts')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('kind', 20);                                    // admission | class_fee | card_replace
            $table->foreignId('admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->foreignId('class_category_id')->nullable()->constrained('class_categories')->nullOnDelete();
            $table->date('fee_month')->nullable();                         // monthly class fee
            $table->foreignId('class_session_id')->nullable()->constrained('class_sessions')->nullOnDelete(); // per class day
            $table->string('item_key', 50);                                // paid once: class_fee:12:2026-12 ...
            $table->string('description', 150);
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            $table->index('receipt_id');
            $table->index(['tenant_id', 'student_id', 'item_key']);
            $table->index(['tenant_id', 'class_category_id', 'fee_month']);
            $table->index(['tenant_id', 'kind', 'student_id']);
        });

        Schema::create('card_replacements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('client_uuid');
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('old_card', 50);
            $table->string('new_card', 50);
            $table->string('reason', 10);                                  // lost | damaged | stolen | other
            $table->string('note', 255)->nullable();
            $table->foreignId('receipt_id')->nullable()->constrained('receipts')->nullOnDelete();
            $table->foreignId('replaced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'student_id']);
            $table->index(['tenant_id', 'created_at']);
        });

        // Tute given for a month (with the fee or later)
        Schema::create('student_tutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->cascadeOnDelete();
            $table->date('month');
            $table->foreignId('receipt_id')->nullable()->constrained('receipts')->nullOnDelete();
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['student_id', 'class_category_id', 'month']);
            $table->index(['tenant_id', 'month']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->date('date');
            $table->string('category', 60);                 // Hall rent, Printing & tutes ...
            $table->string('description', 255)->nullable();
            $table->decimal('amount', 10, 2);
            $table->string('payment_method', 20)->default('cash');
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('student_tutes');
        Schema::dropIfExists('card_replacements');
        Schema::dropIfExists('receipt_items');
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('admissions');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('enrollments');
    }
};
