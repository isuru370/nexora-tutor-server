<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Printed student ID cards, made by the Nexora super admin for each tutor.
 *
 *   users.is_super_admin   NexoraIT staff (web panel /admin)
 *   tenants.card_prefix    SSM  -> cards SSM0001, SSM0002 ...
 *   card_designs           the tutor's card: background image (in the DB)
 *                          and where the QR code and the number go
 *   id_cards               every card number made; free until a student gets it,
 *                          disabled when lost (Replace card in the app)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('role');
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('card_prefix', 10)->nullable()->unique()->after('subject');
            $table->unsignedInteger('last_card_number')->default(0)->after('card_prefix');
        });

        Schema::create('card_designs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->decimal('width_mm', 5, 1)->default(85.6);    // CR80 ID card
            $table->decimal('height_mm', 5, 1)->default(54.0);
            $table->string('background_mime', 30)->nullable();
            $table->longText('background')->nullable();           // base64
            // {"qr": {"x":..,"y":..,"size":..}, "number": {"x":..,"y":..,"font":..,"color":"#..","bold":true,"align":"center"}}
            $table->json('layout')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('id_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('number', 50);                          // SSM0001
            $table->unsignedInteger('sequence');                   // 1
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->timestamp('printed_at')->nullable();           // first ZIP download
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

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['card_prefix']);
            $table->dropColumn(['card_prefix', 'last_card_number']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_super_admin');
        });
    }
};
