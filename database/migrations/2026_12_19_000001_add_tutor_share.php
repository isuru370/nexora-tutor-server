<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Some classes are held at an institute that keeps a share of the fees.
 *  - tutor_classes.tutor_percent: the tutor's share of class fees (100 = all)
 *  - receipt_items.tutor_amount / institute_amount: the split, kept when
 *    the payment is made, so a later % change never changes old receipts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tutor_classes', function (Blueprint $table) {
            $table->decimal('tutor_percent', 5, 2)->default(100)->after('subject_id');
        });

        Schema::table('receipt_items', function (Blueprint $table) {
            $table->decimal('tutor_amount', 10, 2)->nullable()->after('amount');
            $table->decimal('institute_amount', 10, 2)->default(0)->after('tutor_amount');
        });

        // Every payment so far is 100% the tutor's
        DB::table('receipt_items')->update(['tutor_amount' => DB::raw('amount'), 'institute_amount' => 0]);
    }

    public function down(): void
    {
        Schema::table('receipt_items', function (Blueprint $table) {
            $table->dropColumn(['tutor_amount', 'institute_amount']);
        });
        Schema::table('tutor_classes', function (Blueprint $table) {
            $table->dropColumn('tutor_percent');
        });
    }
};
