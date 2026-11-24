<?php

namespace App\Hr\Models;

class SalaryChange extends HrModel
{
    protected $table = 'hr_salary_changes';

    protected $casts = [
        'effective_from' => 'date',
        'old_basic' => 'decimal:2',
        'new_basic' => 'decimal:2',
        'old_allowances' => 'decimal:2',
        'new_allowances' => 'decimal:2',
    ];

    public function requester(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'requested_by');
    }
}
