<?php

namespace App\Hr\Models;

class OnboardingTemplateTask extends HrModel
{
    protected $table = 'hr_onboarding_template_tasks';

    protected $casts = [
        'mandatory' => 'boolean',
    ];
}
