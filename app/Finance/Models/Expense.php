<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prod table finance_expenses. Rows created by the current prod Finance
 * screens have status "legacy" (recorded before the ledger existed).
 *
 * payment_mode: paid   = paid straight from a money account
 *               claim  = staff paid, company reimburses later
 */
class Expense extends FinanceModel
{
    use HasApprovals, HasAttachments;

    public const DOC_TYPE = 'expense';
    public const ATTACH_TYPE = 'expense';

    protected $table = 'finance_expenses';

    protected $casts = ['amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'spent_at' => 'date',
        'approved_at' => 'datetime', 'receipt_verified_at' => 'datetime'];

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function claimant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimant_user_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'receipt_verified_by');
    }

    public function hasReceipt(): bool
    {
        return (bool) $this->receipt_path || $this->attachments()->exists();
    }

    public function approvalTitle(): string
    {
        return ($this->payment_mode === 'claim' ? 'Staff claim ' : 'Expense ').($this->number ?? '#'.$this->id).' · '.$this->label;
    }
}
