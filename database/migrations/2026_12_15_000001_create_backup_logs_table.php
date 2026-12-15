<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // One row for every database backup (php artisan nexora:backup)
    public function up(): void
    {
        Schema::create('backup_logs', function (Blueprint $table) {
            $table->id();
            $table->string('status', 10)->default('pending');   // pending / success / failed
            $table->string('file_name')->nullable();
            $table->unsignedBigInteger('size')->nullable();       // bytes of the zip
            $table->string('drive_file_id')->nullable();
            $table->unsignedSmallInteger('removed')->default(0); // old backups removed from Drive
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_logs');
    }
};
