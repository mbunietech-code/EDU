<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollItem extends FinanceModel
{
    protected $table = 'finance_payroll_items';

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'finance_payroll_period_id');
    }

    public function maskedAccount(): string
    {
        $n = (string) ($this->bank_account_number ?: $this->mobile_money);

        return $n === '' ? '—' : '••••'.substr($n, -4);
    }
}
