<?php

namespace App\Finance\Models;

/** Prod table finance_departments, shared with HR; used as cost centres. */
class Department extends FinanceModel
{
    protected $table = 'finance_departments';

    public function scopeActive($q)
    {
        return $q->where('status', 'active')->orderBy('name');
    }
}
