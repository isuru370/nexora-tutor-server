<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Students, their photos, printed QR ID cards */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            // Made on the phone (offline): the same uuid sent twice makes one student
            $table->uuid('client_uuid')->nullable();
            // Printed QR card number (one student per card, per tutor)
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

            // Inactive: switched off by the tutor, or 60 days with no attendance
            $table->boolean('is_active')->default(true);
            $table->timestamp('inactive_at')->nullable();
            $table->string('inactive_reason', 20)->nullable();   // manual | no_attendance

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

        // The card design Nexora prints for a tutor
        Schema::create('card_designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->decimal('width_mm', 5, 1)->default(85.6);    // CR80 ID card
            $table->decimal('height_mm', 5, 1)->default(54.0);
            $table->string('background_mime', 30)->nullable();
            $table->longText('background')->nullable();          // base64
            // {"qr": {"x":..,"y":..,"size":..}, "number": {"x":..,"y":..,"font":..,"color":"#..","bold":true,"align":"center"}}
            $table->json('layout')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('id_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('number', 50);                         // SSM0001
            $table->unsignedInteger('sequence');                  // 1
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->timestamp('printed_at')->nullable();          // first ZIP download
            $table->unsignedSmallInteger('print_count')->default(0);
            // Lost / replaced card: can never be used again
            $table->timestamp('disabled_at')->nullable();
            $table->string('disabled_reason', 100)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->unique(['tenant_id', 'sequence']);
            $table->index(['tenant_id', 'printed_at']);
            $table->index(['tenant_id', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('id_cards');
        Schema::dropIfExists('card_designs');
        Schema::dropIfExists('student_photos');
        Schema::dropIfExists('students');
    }
};
