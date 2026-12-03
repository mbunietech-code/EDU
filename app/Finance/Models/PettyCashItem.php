<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A small daily cost paid from the office petty cash float. */
class PettyCashItem extends FinanceModel
{
    protected $table = 'finance_petty_cash_items';

    protected $casts = ['spent_at' => 'date', 'amount' => 'decimal:2'];

    public function period(): BelongsTo
    {
        return $this->belongsTo(PettyCashPeriod::class, 'period_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class, 'expense_id');
    }
}
