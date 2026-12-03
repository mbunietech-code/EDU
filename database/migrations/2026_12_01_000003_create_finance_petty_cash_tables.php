<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly petty cash: a float the office keeps for small daily costs (luku,
 * bando, transport). Each month carries what is left, adds a top-up and lists
 * the spending, so the balance is always visible.
 *
 * Items can later be linked to a finance expense (expense_id); until then the
 * business model page subtracts them from the pool so profit is not overstated.
 *
 * Live database: database/alters/0056_2026_12_01_finance_petty_cash.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finance_petty_cash_periods')) {
            Schema::create('finance_petty_cash_periods', function (Blueprint $table) {
                $table->id();
                $table->date('month')->unique();
                $table->decimal('target_amount', 14, 2)->default(0);
                $table->decimal('top_up_amount', 14, 2)->default(0);
                $table->string('source', 20)->default('carry');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('finance_petty_cash_items')) {
            Schema::create('finance_petty_cash_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('period_id')->constrained('finance_petty_cash_periods')->cascadeOnDelete();
                $table->date('spent_at');
                $table->string('category', 60);
                $table->string('description')->nullable();
                $table->decimal('amount', 14, 2);
                $table->foreignId('expense_id')->nullable()->constrained('finance_expenses')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['period_id', 'spent_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_petty_cash_items');
        Schema::dropIfExists('finance_petty_cash_periods');
    }
};
