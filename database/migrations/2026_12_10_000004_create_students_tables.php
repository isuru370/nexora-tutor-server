<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Students of a teacher.
 *
 *   students        details; card_number = the number on the printed QR card
 *   student_photos  the photo itself (small JPEG, base64) in the database,
 *                   so nothing is kept in server files
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            // Made on the phone (offline): the same uuid sent twice makes one student
            $table->uuid('client_uuid')->nullable();

            // Printed QR card number (one student per card, per teacher)
            $table->string('card_number', 50);

            // Phone quick form
            $table->string('initial_name', 100);                 // S. Perera
            $table->string('gender', 10);                        // male | female
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->string('guardian_mobile', 15);               // 94XXXXXXXXX, SMS go here

            // Web: all details (optional)
            $table->string('full_name', 150)->nullable();
            $table->date('birthday')->nullable();
            $table->string('school', 150)->nullable();
            $table->string('student_mobile', 15)->nullable();
            $table->string('whatsapp_mobile', 15)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('nic', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('guardian_name', 150)->nullable();
            $table->string('guardian_nic', 20)->nullable();
            $table->text('note')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamp('photo_updated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'card_number']);
            $table->unique(['tenant_id', 'client_uuid']);
            $table->index(['tenant_id', 'is_active']);
            $table->index(['tenant_id', 'grade_id']);
            $table->index(['tenant_id', 'guardian_mobile']);
            $table->index(['tenant_id', 'initial_name']);
        });

        Schema::create('student_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('student_id')->unique()->constrained('students')->cascadeOnDelete();
            $table->string('mime', 30)->default('image/jpeg');
            $table->unsignedInteger('size');                     // bytes
            $table->longText('data');                            // base64
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_photos');
        Schema::dropIfExists('students');
    }
};
