<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** One month of the office petty cash float. */
class PettyCashPeriod extends FinanceModel
{
    protected $table = 'finance_petty_cash_periods';

    protected $casts = [
        'month' => 'date',
        'target_amount' => 'decimal:2',
        'top_up_amount' => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PettyCashItem::class, 'period_id')->latest('spent_at')->latest('id');
    }
}
