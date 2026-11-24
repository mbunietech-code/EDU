<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoanRepayment extends FinanceModel
{
    protected $table = 'finance_loan_repayments';

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'date'];

    public function capitalEntry(): BelongsTo
    {
        return $this->belongsTo(CapitalEntry::class, 'finance_capital_entry_id');
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }
}
