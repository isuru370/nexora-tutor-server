<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for tutors with many students (found by checking the query plan
 * of every page): each starts with tenant_id because every query has the
 * tenant scope, then the column the page looks for.
 */
return new class extends Migration
{
    private const INDEXES = [
        'class_sessions' => [['tenant_id', 'class_category_id', 'date']],          // class report, month days, next class
        'enrollments' => [['tenant_id', 'class_category_id', 'is_active']],       // class roster, dashboard counts
        'receipt_items' => [['tenant_id', 'kind', 'student_id']],                 // dashboard, unpaid admissions, fees
        'receipts' => [['tenant_id', 'student_id']],                              // student page, receipts of a student
        'attendances' => [['tenant_id', 'class_category_id', 'marked_at']],       // month count, reports
        'card_replacements' => [['tenant_id', 'created_at']],                     // card replace report
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $t) use ($indexes) {
                foreach ($indexes as $columns) {
                    $t->index($columns);
                }
            });
        }

        // MySQL makes an index for every foreign key by itself; SQLite does not
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('receipt_items', fn (Blueprint $t) => $t->index('receipt_id'));
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('receipt_items', fn (Blueprint $t) => $t->dropIndex(['receipt_id']));
        }
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $t) use ($indexes) {
                foreach ($indexes as $columns) {
                    $t->dropIndex($columns);
                }
            });
        }
    }
};
