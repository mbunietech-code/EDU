<?php

namespace App\Hr\Models;

class LeaveType extends HrModel
{
    protected $table = 'hr_leave_types';

    protected $casts = [
        'worker_types' => 'array',
        'paid' => 'boolean',
        'requires_document' => 'boolean',
        'is_active' => 'boolean',
        'days_per_year' => 'decimal:2',
    ];
}
