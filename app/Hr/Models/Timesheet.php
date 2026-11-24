<?php

namespace App\Hr\Models;

class Timesheet extends HrModel
{
    protected $table = 'hr_timesheets';

    protected $casts = [
        'week_start' => 'date',
        'hours' => 'decimal:2',
        'overtime_hours' => 'decimal:2',
    ];
}
