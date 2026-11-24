<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Prod table finance_payroll_periods.
 *
 * Boundary with HR: HR prepares the run and sets status "submitted"
 * (via the HR system / API). Finance reviews, returns or approves it,
 * posts the accrual, then authorises the payout. HR never releases money.
 *
 * Statuses: draft (HR working) → submitted → reviewed → approved → paid
 *           returned (back to HR with a reason)
 */
class PayrollPeriod extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'payroll';

    public const STATUSES = [
        'draft' => 'Draft (HR)',
        'submitted' => 'Submitted by HR',
        'reviewed' => 'Reviewed by Finance',
        'pending_approval' => 'Awaiting approval',
        'approved' => 'Approved, not yet paid',
        'paid' => 'Paid',
        'returned' => 'Returned to HR',
    ];

    protected $table = 'finance_payroll_periods';

    protected $casts = ['period_month' => 'date', 'prepared_at' => 'datetime', 'approved_at' => 'datetime', 'paid_at' => 'datetime',
        'hr_submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class, 'finance_payroll_period_id')->orderBy('staff_name');
    }

    public function statutoryReturns(): HasMany
    {
        return $this->hasMany(StatutoryReturn::class, 'finance_payroll_period_id');
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_submitted_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /** Employer-side statutory cost on top of gross pay. */
    public function employerStatutory(): float
    {
        return round((float) $this->nssf_employer + (float) $this->sdl_amount + (float) $this->wcf_amount, 2);
    }

    public function approvalTitle(): string
    {
        return 'Payroll '.$this->name;
    }
}
