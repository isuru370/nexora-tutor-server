<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Nexora Tutor has no free trial: tutors are approved by Nexora instead. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('tenants')->where('plan', 'trial')->update(['plan' => 'standard']);

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('plan', 30)->default('standard')->change();
            $table->dropColumn('trial_ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('plan', 30)->default('trial')->change();
            $table->date('trial_ends_at')->nullable();
        });
    }
};
