<?php

namespace App\Hr\Models;

class BenefitPlan extends HrModel
{
    protected $table = 'hr_benefit_plans';

    protected $casts = [
        'worker_types' => 'array',
        'is_active' => 'boolean',
        'employer_contribution' => 'decimal:2',
        'employee_contribution' => 'decimal:2',
    ];

    public function enrollments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BenefitEnrollment::class, 'plan_id');
    }
}
