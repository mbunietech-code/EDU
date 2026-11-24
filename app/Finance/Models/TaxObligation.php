<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxObligation extends FinanceModel
{
    use HasApprovals, HasAttachments;

    public const DOC_TYPE = 'tax_filing';
    public const ATTACH_TYPE = 'tax_obligation';

    public const TYPES = [
        'vat' => 'VAT return', 'withholding' => 'Withholding tax', 'paye' => 'PAYE', 'nssf' => 'NSSF',
        'sdl' => 'SDL', 'wcf' => 'WCF', 'corporate' => 'Corporate income tax', 'other' => 'Other',
    ];

    public const FLOW = ['draft', 'prepared', 'verified', 'approved', 'filed', 'paid'];

    protected $table = 'finance_tax_obligations';

    protected $casts = ['period_start' => 'date', 'period_end' => 'date', 'due_date' => 'date', 'amount' => 'decimal:2', 'filed_at' => 'datetime'];

    public function liabilityAccount(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'liability_account_id');
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isOverdue(): bool
    {
        return ! in_array($this->status, ['filed', 'paid'], true) && $this->due_date->lt(today());
    }

    public function approvalTitle(): string
    {
        return (self::TYPES[$this->tax_type] ?? $this->tax_type).' '.$this->period_label;
    }
}
