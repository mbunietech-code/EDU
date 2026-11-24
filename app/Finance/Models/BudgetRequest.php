<?php

namespace App\Finance\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Budget requests sent by other MbunieHub systems (Digital Marketing campaigns, HR ...). */
class BudgetRequest extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'budget_request';

    public const SYSTEMS = ['digital_marketing' => 'Digital Marketing', 'hr' => 'HR', 'other' => 'Other'];

    protected $table = 'finance_budget_requests';

    protected $casts = ['amount' => 'decimal:2', 'needed_by' => 'date', 'decided_at' => 'datetime'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function approvalTitle(): string
    {
        return (self::SYSTEMS[$this->source_system] ?? $this->source_system).' budget request: '.$this->title;
    }
}
