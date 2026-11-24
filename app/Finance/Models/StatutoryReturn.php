<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Prod table finance_statutory_returns (PAYE, NSSF, SDL, WCF per payroll month). */
class StatutoryReturn extends FinanceModel
{
    protected $table = 'finance_statutory_returns';

    public const LIABILITY_KEYS = [
        'paye' => 'paye_payable',
        'nssf' => 'nssf_payable',
        'sdl' => 'sdl_payable',
        'wcf' => 'wcf_payable',
    ];

    protected $casts = ['amount' => 'decimal:2', 'due_date' => 'date', 'paid_at' => 'date'];

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'finance_payroll_period_id');
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'paid' && $this->due_date->lt(today());
    }
}
