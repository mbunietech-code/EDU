<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each director deposits money under their own control number. The money is a
 * loan (credit) to the business, not owner capital, and is repaid before profit
 * is shared. Kept on the entry so historic entries can be grouped per director.
 *
 * Live database: database/alters/0055_2026_12_01_finance_capital_control_number.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('finance_capital_entries', 'control_number')) {
            Schema::table('finance_capital_entries', function (Blueprint $table) {
                $table->string('control_number', 40)->nullable()->after('owner_name')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('finance_capital_entries', 'control_number')) {
            Schema::table('finance_capital_entries', function (Blueprint $table) {
                $table->dropColumn('control_number');
            });
        }
    }
};
