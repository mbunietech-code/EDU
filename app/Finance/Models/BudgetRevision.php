<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetRevision extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'budget_revision';

    protected $table = 'finance_budget_revisions';

    protected $casts = ['change_amount' => 'decimal:2', 'approved_at' => 'datetime'];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approvalTitle(): string
    {
        return 'Budget revision on '.$this->budget?->name.' · '.$this->account?->name;
    }
}
