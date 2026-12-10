<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A teacher's own category names: Theory, Revision, Paper class,
 * Group class, Individual ... (added from the phone or the web).
 * class_categories point to one of them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::table('class_categories', function (Blueprint $table) {
            $table->foreignId('category_type_id')
                ->nullable()
                ->after('tutor_class_id')
                ->constrained('category_types')
                ->nullOnDelete();
        });

        // Classes made before this table: give their categories a type
        $now = now();
        $rows = DB::table('class_categories')->select('tenant_id', 'name')->distinct()->get();

        foreach ($rows as $row) {
            DB::table('category_types')->insertOrIgnore([
                'tenant_id' => $row->tenant_id,
                'name' => $row->name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $typeId = DB::table('category_types')
                ->where('tenant_id', $row->tenant_id)
                ->where('name', $row->name)
                ->value('id');

            DB::table('class_categories')
                ->where('tenant_id', $row->tenant_id)
                ->where('name', $row->name)
                ->update(['category_type_id' => $typeId]);
        }
    }

    public function down(): void
    {
        Schema::table('class_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_type_id');
        });

        Schema::dropIfExists('category_types');
    }
};
