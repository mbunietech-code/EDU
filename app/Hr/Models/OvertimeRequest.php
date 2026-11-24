<?php

namespace App\Hr\Models;

class OvertimeRequest extends HrModel
{
    protected $table = 'hr_overtime_requests';

    protected $casts = [
        'date' => 'date',
        'hours' => 'decimal:2',
    ];
}
