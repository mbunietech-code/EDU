<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Budget extends FinanceModel
{
    use HasApprovals;

    public const DOC_TYPE = 'budget';

    protected $table = 'finance_budgets';

    protected $casts = ['total' => 'decimal:2', 'approved_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(BudgetRevision::class)->latest('id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function approvalTitle(): string
    {
        return 'Budget '.$this->name.' (FY '.$this->fiscal_year.', v'.$this->version.')';
    }
}
