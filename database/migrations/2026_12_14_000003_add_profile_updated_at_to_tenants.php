<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** When the tutor last changed their own profile (not admin changes, not logins) */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->timestamp('profile_updated_at')->nullable()->after('profile_completed_at');
        });

        DB::table('tenants')->whereNotNull('profile_completed_at')->update(['profile_updated_at' => DB::raw('profile_completed_at')]);
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('profile_updated_at');
        });
    }
};
