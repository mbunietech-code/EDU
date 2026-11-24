<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MoneyTransfer extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'transfer';

    protected $table = 'finance_money_transfers';

    protected $casts = ['amount' => 'decimal:2', 'transferred_at' => 'date'];

    public function from(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'from_account_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'to_account_id');
    }

    public function approvalTitle(): string
    {
        return 'Transfer '.$this->from?->name.' to '.$this->to?->name;
    }
}
