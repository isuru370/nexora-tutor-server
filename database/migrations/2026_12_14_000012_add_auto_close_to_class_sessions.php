<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class days close by themselves 2 hours after the class ends:
 *   attendance marked -> completed      none -> cancelled (auto_cancelled)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('cancelled_at');
            $table->boolean('auto_cancelled')->default(false)->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn(['completed_at', 'auto_cancelled']);
        });
    }
};
