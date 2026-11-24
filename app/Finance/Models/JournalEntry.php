<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends FinanceModel
{
    use HasApprovals, HasAttachments;

    public const DOC_TYPE = 'journal';
    public const ATTACH_TYPE = 'journal';

    /** Entries that can be reversed directly; others are corrected through their source document. */
    public const REVERSIBLE_SOURCES = ['manual', 'opening', 'bank_adjustment', 'year_end'];

    protected $table = 'finance_journal_entries';

    protected $casts = ['entry_date' => 'date', 'posted_at' => 'datetime', 'is_manual' => 'boolean', 'total' => 'decimal:2'];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class, 'fiscal_period_id');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_entry_id');
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function sourceLabel(): string
    {
        return match ($this->source_type) {
            'invoice' => 'Invoice', 'invoice_payment' => 'Collection', 'credit_note' => 'Credit note',
            'bill' => 'Supplier bill', 'bill_payment' => 'Supplier payment', 'expense' => 'Expense',
            'expense_payment' => 'Claim reimbursement', 'capital' => 'Capital', 'loan_repayment' => 'Loan repayment',
            'transfer' => 'Transfer', 'payroll' => 'Payroll', 'payroll_payment' => 'Payroll payout',
            'statutory_payment' => 'Statutory payment', 'tax_payment' => 'Tax payment', 'opening' => 'Opening balance',
            'main_payment' => 'Main-site sale', 'reversal' => 'Reversal', 'manual', null => 'Manual journal',
            default => ucfirst(str_replace('_', ' ', $this->source_type)),
        };
    }
}
