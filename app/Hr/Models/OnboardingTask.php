<?php

namespace App\Hr\Models;

class OnboardingTask extends HrModel
{
    protected $table = 'hr_onboarding_tasks';

    protected $casts = [
        'due_on' => 'date',
        'mandatory' => 'boolean',
        'completed_at' => 'datetime',
    ];

    public function onboarding(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Onboarding::class, 'onboarding_id');
    }

    public function completer(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'completed_by');
    }
}
