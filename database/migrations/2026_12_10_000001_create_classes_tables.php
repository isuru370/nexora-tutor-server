<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A teacher's class:
 *
 *   tutor_classes      Grade 11 Maths
 *   class_categories   Theory (Sat 8-10, Jan-Dec, monthly) / Revision / Paper ...
 *   fee_options        Theory: Normal 2000, 50% 1000, Special 500
 *   class_sessions     one row per class day (generated weekly)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tutor_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            // Made on the phone (offline): the same uuid sent twice creates one class
            $table->uuid('client_uuid')->nullable();
            $table->string('name', 150);
            $table->string('grade', 50)->nullable();
            $table->string('subject', 100)->nullable();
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
            $table->string('name', 100);                 // Theory, Revision, Paper ...
            $table->string('fee_type', 10);              // monthly | weekly
            $table->unsignedTinyInteger('day_of_week');  // 1 = Monday ... 7 = Sunday
            $table->time('start_time');
            $table->time('end_time');
            $table->date('start_month');                 // first day of the month
            $table->date('end_month');                   // first day of the month
            $table->string('hall', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'tutor_class_id']);
        });

        Schema::create('fee_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->cascadeOnDelete();
            $table->string('name', 100);                 // Normal, 50% discount, With theory ...
            $table->decimal('amount', 10, 2);
            $table->boolean('is_default')->default(false);
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'class_category_id']);
        });

        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('tutor_class_id')->constrained('tutor_classes')->cascadeOnDelete();
            $table->foreignId('class_category_id')->constrained('class_categories')->cascadeOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('status', 15)->default('scheduled'); // scheduled | cancelled
            $table->string('note', 255)->nullable();
            $table->timestamps();

            // One class day per category per date
            $table->unique(['class_category_id', 'date']);
            $table->index(['tenant_id', 'date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_sessions');
        Schema::dropIfExists('fee_options');
        Schema::dropIfExists('class_categories');
        Schema::dropIfExists('tutor_classes');
    }
};
