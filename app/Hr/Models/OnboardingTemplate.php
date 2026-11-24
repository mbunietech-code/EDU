<?php

namespace App\Hr\Models;

class OnboardingTemplate extends HrModel
{
    protected $table = 'hr_onboarding_templates';

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OnboardingTemplateTask::class, 'template_id')->orderBy('sort');
    }
}
