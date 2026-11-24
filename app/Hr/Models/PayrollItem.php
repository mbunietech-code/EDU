<?php

namespace App\Hr\Models;

class PayrollItem extends HrModel
{
    protected $table = 'finance_payroll_items';

    public function staff(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Person::class, 'finance_staff_id');
    }

    public function period(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'finance_payroll_period_id');
    }
}
