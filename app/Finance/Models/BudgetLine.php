<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetLine extends FinanceModel
{
    protected $table = 'finance_budget_lines';

    protected $casts = ['months' => 'array', 'annual_amount' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    /** Budget for fiscal months 1..$upTo. */
    public function toMonth(int $upTo): float
    {
        return round(array_sum(array_slice(array_map('floatval', $this->months ?? []), 0, $upTo)), 2);
    }
}
