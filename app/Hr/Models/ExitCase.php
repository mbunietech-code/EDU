<?php

namespace App\Hr\Models;

class ExitCase extends HrModel
{
    protected $table = 'hr_exit_cases';

    protected $casts = [
        'notice_date' => 'date',
        'last_day' => 'date',
        'finance_verified' => 'boolean',
        'final_settlement' => 'decimal:2',
        'completed_at' => 'datetime',
    ];

    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ExitTask::class, 'exit_case_id')->orderBy('id');
    }
}
