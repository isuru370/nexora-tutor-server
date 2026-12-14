<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * admissions.type    new_student (popup when a student is added) | card_replace (Replace card page)
 * card_replacements  every replaced card: old -> new, why, and the fee receipt (if paid)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admissions', function (Blueprint $table) {
            $table->string('type', 20)->default('new_student')->after('amount');
        });

        Schema::create('card_replacements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('client_uuid');
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('old_card', 50);
            $table->string('new_card', 50);
            $table->enum('reason', ['lost', 'damaged', 'stolen', 'other']);
            $table->string('note', 255)->nullable();
            $table->foreignId('receipt_id')->nullable()->constrained('receipts')->nullOnDelete();
            $table->foreignId('replaced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_replacements');

        Schema::table('admissions', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
