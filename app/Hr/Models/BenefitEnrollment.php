<?php

namespace App\Hr\Models;

class BenefitEnrollment extends HrModel
{
    protected $table = 'hr_benefit_enrollments';

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    public function plan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(BenefitPlan::class, 'plan_id');
    }
}
