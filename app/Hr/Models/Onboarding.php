<?php

namespace App\Hr\Models;

class Onboarding extends HrModel
{
    protected $table = 'hr_onboardings';

    protected $casts = [
        'start_date' => 'date',
        'due_date' => 'date',
        'probation_end_date' => 'date',
        'completed_at' => 'datetime',
    ];

    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OnboardingTask::class, 'onboarding_id')->orderBy('id');
    }

    public function template(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(OnboardingTemplate::class, 'template_id');
    }
}
