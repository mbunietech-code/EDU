<?php

namespace App\Hr\Models;

class AttendanceCorrection extends HrModel
{
    protected $table = 'hr_attendance_corrections';

    protected $casts = [
        'date' => 'date',
    ];
}
