<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Grades, subjects, classes, categories (Theory ...), time tables, fees, class days */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        // The tutor's list of category names (Theory, Revision, Paper class ...)
        Schema::create('category_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('tutor_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            // Made on the phone (offline): the same uuid sent twice creates one class
            $table->uuid('client_uuid')->nullable();
            $table->string('name', 150);
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'is_active']);
        });

        Schema::create('class_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('tutor_class_id')->constrained('tutor_classes')->cascadeOnDelete();
            $table->foreignId('category_type_id')->nullable()->constrained('category_types')->nullOnDelete();
            $table->string('name', 100);                 // Theory, Revision, Paper ...
            $table->string('fee_type', 10);              // monthly | weekly (per class day)
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'tutor_class_id']);
        });

        Schema::create('class_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week');  // 1 = Monday ... 7 = Sunday
            $table->time('start_time');
            $table->time('end_time');
            $table->date('start_month');                 // first day of the month
            $table->date('end_month');                   // first day of the month
            $table->string('hall', 100)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'class_category_id']);
            $table->index(['tenant_id', 'day_of_week']);
        });

        Schema::create('fee_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->cascadeOnDelete();
            $table->string('name', 100);                 // Normal, 50% discount ...
            $table->decimal('amount', 10, 2);
            $table->boolean('is_default')->default(false);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'class_category_id']);
        });

        // One row per class day (made from the time table, or an extra day)
        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('tutor_class_id')->constrained('tutor_classes')->cascadeOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->cascadeOnDelete();
            $table->foreignId('class_schedule_id')->nullable()->constrained('class_schedules')->cascadeOnDelete(); // null = extra day
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('hall', 100)->nullable();
            $table->string('status', 15)->default('scheduled');   // scheduled | cancelled | completed
            $table->boolean('is_extra')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->boolean('auto_cancelled')->default(false);    // closed with no attendance
            $table->string('note', 255)->nullable();
            $table->timestamps();

            // One class day per time table row per date
            $table->unique(['class_schedule_id', 'date']);
            $table->index(['tenant_id', 'date', 'status']);
            $table->index(['tenant_id', 'class_category_id', 'date']);
            $table->index(['tutor_class_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_sessions');
        Schema::dropIfExists('fee_options');
        Schema::dropIfExists('class_schedules');
        Schema::dropIfExists('class_categories');
        Schema::dropIfExists('tutor_classes');
        Schema::dropIfExists('category_types');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('grades');
    }
};
