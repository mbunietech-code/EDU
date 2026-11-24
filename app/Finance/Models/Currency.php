<?php

namespace App\Finance\Models;

class Currency extends FinanceModel
{
    protected $table = 'finance_currencies';

    protected $casts = ['rate_to_base' => 'decimal:6', 'is_base' => 'boolean', 'is_active' => 'boolean'];
}
