<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Teachers who signed up before category_types existed: give them the
 * starting names (Theory, Revision, Paper class). Safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            foreach (['Theory', 'Revision', 'Paper class'] as $i => $name) {
                DB::table('category_types')->insertOrIgnore([
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'sort_order' => $i,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Keep the names: classes may use them
    }
};
