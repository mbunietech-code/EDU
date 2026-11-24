<?php

namespace App\Hr\Models;

class ShiftTemplate extends HrModel
{
    protected $table = 'hr_shift_templates';

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
