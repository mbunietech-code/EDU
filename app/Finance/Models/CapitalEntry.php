<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Prod table finance_capital_entries, extended with movement type and workflow. */
class CapitalEntry extends FinanceModel
{
    use HasApprovals, HasAttachments;

    public const DOC_TYPE = 'capital';
    public const ATTACH_TYPE = 'capital';

    public const MOVEMENTS = [
        'contribution' => 'Owner contribution',
        'withdrawal' => 'Capital withdrawal',
        'loan' => 'Loan received',
        'retained_earnings' => 'Retained earnings transfer',
    ];

    protected $table = 'finance_capital_entries';

    protected $casts = ['amount' => 'decimal:2', 'received_at' => 'date', 'is_loan' => 'boolean', 'approved_at' => 'datetime'];

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class, 'finance_capital_entry_id');
    }

    public function movementLabel(): string
    {
        if ($this->movement_type) {
            return self::MOVEMENTS[$this->movement_type] ?? $this->movement_type;
        }

        return $this->is_loan ? 'Loan (legacy)' : 'Contribution (legacy)';
    }

    public function approvalTitle(): string
    {
        return $this->movementLabel().': '.$this->label;
    }
}
