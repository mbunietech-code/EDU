<?php

namespace App\Hr\Models;

class Attendance extends HrModel
{
    protected $table = 'hr_attendance';

    protected $casts = [
        'date' => 'date',
    ];
}
