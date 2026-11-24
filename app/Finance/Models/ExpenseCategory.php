<?php

namespace App\Finance\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpenseCategory extends FinanceModel
{
    protected $table = 'finance_expense_categories';

    protected $casts = ['requires_receipt' => 'boolean', 'is_active' => 'boolean'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(GlAccount::class, 'gl_account_id');
    }
}
