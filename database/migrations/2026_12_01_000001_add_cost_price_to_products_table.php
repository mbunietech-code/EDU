<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What one subscription costs us (the capital tied up in each sale).
 * The business model page subtracts this from the selling price and returns
 * the cost to capital, leaving only the gross profit in the pool.
 *
 * Live database: database/alters/0054_2026_12_01_products_cost_price.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'cost_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('cost_price', 16, 2)->default(0)->after('price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'cost_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('cost_price');
            });
        }
    }
};
