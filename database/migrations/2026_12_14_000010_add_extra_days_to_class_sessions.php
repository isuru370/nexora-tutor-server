<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class days the tutor adds by hand (an extra day) have no weekly schedule.
 *   class_schedule_id  null for an extra day
 *   is_extra           added by hand
 *   cancelled_at       when it was cancelled (note = why)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropForeign(['class_schedule_id']);
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('class_schedule_id')->nullable()->change();
            $table->foreign('class_schedule_id')->references('id')->on('class_schedules')->cascadeOnDelete();
            $table->boolean('is_extra')->default(false)->after('status');
            $table->timestamp('cancelled_at')->nullable()->after('is_extra');
        });
    }

    public function down(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn(['is_extra', 'cancelled_at']);
        });
    }
};
