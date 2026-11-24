<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatementLine extends FinanceModel
{
    protected $table = 'finance_bank_statement_lines';

    protected $casts = ['txn_date' => 'date', 'amount' => 'decimal:2', 'matched_at' => 'datetime'];

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function journalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class);
    }
}
