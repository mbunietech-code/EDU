<?php

namespace App\Hr\Models;

class PayrollPeriod extends HrModel
{
    protected $table = 'finance_payroll_periods';

    protected $casts = [
        'period_month' => 'date',
        'hr_submitted_at' => 'datetime',
        'hr_approved_at' => 'datetime',
        'approved_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function items(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PayrollItem::class, 'finance_payroll_period_id')->orderBy('staff_name');
    }
}
