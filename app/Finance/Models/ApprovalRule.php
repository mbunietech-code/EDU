<?php

namespace App\Finance\Models;

class ApprovalRule extends FinanceModel
{
    protected $table = 'finance_approval_rules';

    protected $casts = ['min_amount' => 'decimal:2', 'max_amount' => 'decimal:2', 'is_active' => 'boolean'];
}
