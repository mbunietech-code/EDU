<?php

namespace App\Hr\Models;

class PublicHoliday extends HrModel
{
    protected $table = 'hr_public_holidays';

    protected $casts = [
        'date' => 'date',
    ];
}
