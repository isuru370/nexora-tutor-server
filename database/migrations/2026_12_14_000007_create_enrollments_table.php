<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student in a class category (Grade 10 Maths - Theory).
 * One row per category: Theory and Revision are two rows.
 *   fee_option_id  the price the student pays (null with a free card)
 *   free_card      pays nothing for this category
 */
return new class extends Migration
{
    public function up(): void
    {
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
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
