<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends FinanceModel
{
    protected $table = 'finance_journal_lines';

    protected $casts = ['debit' => 'decimal:2', 'credit' => 'decimal:2'];

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }
}
