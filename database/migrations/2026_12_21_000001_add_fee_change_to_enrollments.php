<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student's fee (Normal / Half / Free card) can be changed. The change
 * counts from fee_from: months and class days before it keep the old
 * setting (was_free), so old dues and old free months stay as they were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->date('fee_from')->nullable()->after('free_card');
            $table->boolean('was_free')->default(false)->after('fee_from');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn(['fee_from', 'was_free']);
        });
    }
};
