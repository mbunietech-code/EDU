<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditNote extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'credit_note';

    protected $table = 'finance_credit_notes';

    protected $casts = ['issue_date' => 'date', 'amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'approved_at' => 'datetime'];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function total(): float
    {
        return round((float) $this->amount + (float) $this->tax_amount, 2);
    }

    public function approvalTitle(): string
    {
        return 'Credit note '.$this->number.' on '.$this->invoice?->number;
    }
}
