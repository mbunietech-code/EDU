<?php

namespace App\Finance\Models;

class IntegrationKey extends FinanceModel
{
    protected $table = 'finance_integration_keys';

    protected $casts = ['scopes' => 'array', 'is_active' => 'boolean', 'last_used_at' => 'datetime'];
}
