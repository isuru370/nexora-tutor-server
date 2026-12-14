<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class fees go on the same receipts (RCE-00001 ...) as admissions:
 *   monthly category  -> one item per month   (fee_month = 2027-01-01)
 *   per class         -> one item per day the student came (class_session_id)
 * Also: how it was paid, tutes given, and the "no attendance" rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipt_items', function (Blueprint $table) {
            $table->foreignId('enrollment_id')->nullable()->after('admission_id')->constrained('enrollments')->nullOnDelete();
            $table->foreignId('class_category_id')->nullable()->after('enrollment_id')->constrained('class_categories')->nullOnDelete();
            $table->date('fee_month')->nullable()->after('class_category_id');
            $table->foreignId('class_session_id')->nullable()->after('fee_month')->constrained('class_sessions')->nullOnDelete();

            $table->index(['tenant_id', 'class_category_id', 'fee_month']);
        });

        Schema::table('receipts', function (Blueprint $table) {
            $table->string('payment_method', 20)->default('cash')->after('total');   // cash | card | bank_transfer | online | cheque
            $table->string('reference_no', 60)->nullable()->after('payment_method');
        });

        Schema::table('tenants', function (Blueprint $table) {
            // A month with no attendance is not counted as unpaid
            $table->boolean('payment_no_attendance')->default(false)->after('sms_class_fee');
        });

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
    }

    public function down(): void
    {
        Schema::dropIfExists('student_tutes');
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('payment_no_attendance'));
        Schema::table('receipts', fn (Blueprint $table) => $table->dropColumn(['payment_method', 'reference_no']));
        Schema::table('receipt_items', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'class_category_id', 'fee_month']);
            $table->dropConstrainedForeignId('class_session_id');
            $table->dropConstrainedForeignId('class_category_id');
            $table->dropConstrainedForeignId('enrollment_id');
            $table->dropColumn('fee_month');
        });
    }
};
