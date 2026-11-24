<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankStatement extends FinanceModel
{
    protected $table = 'finance_bank_statements';

    protected $casts = ['period_start' => 'date', 'period_end' => 'date', 'opening_balance' => 'decimal:2',
        'closing_balance' => 'decimal:2', 'closed_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class)->orderBy('txn_date')->orderBy('id');
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
