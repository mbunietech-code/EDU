<?php

namespace App\Hr\Models;

class BalanceAdjustment extends HrModel
{
    protected $table = 'hr_balance_adjustments';

    protected $casts = [
        'days' => 'decimal:2',
    ];
}
