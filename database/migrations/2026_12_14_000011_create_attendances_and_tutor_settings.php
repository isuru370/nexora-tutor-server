<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * attendances   one row per student per class day (QR scan or by hand)
 *               client_uuid: the phone's id, so an offline mark sent twice is one row
 *
 * Tutor settings (tenants):
 *   attendance_before_minutes   mark from this long before the class starts (60)
 *   attendance_after_minutes    until this long after it ends (0)
 *   attendance_no_time_limit    any class of today, any time
 *   sms_attendance              SMS to the parent when marked
 *   sms_schedule                SMS when a class day is cancelled / moved
 *   sms_class_fee               SMS when a class fee is paid (class fees come later)
 */
return new class extends Migration
{
    public function up(): void
    {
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
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('attendance_before_minutes')->default(60)->after('sms_receipts');
            $table->unsignedSmallInteger('attendance_after_minutes')->default(0)->after('attendance_before_minutes');
            $table->boolean('attendance_no_time_limit')->default(false)->after('attendance_after_minutes');
            $table->boolean('sms_attendance')->default(false)->after('attendance_no_time_limit');
            $table->boolean('sms_schedule')->default(false)->after('sms_attendance');
            $table->boolean('sms_class_fee')->default(false)->after('sms_schedule');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'attendance_before_minutes', 'attendance_after_minutes', 'attendance_no_time_limit',
                'sms_attendance', 'sms_schedule', 'sms_class_fee',
            ]);
        });

        Schema::dropIfExists('attendances');
    }
};
