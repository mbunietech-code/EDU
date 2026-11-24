<?php

namespace App\Hr\Models;

class Event extends HrModel
{
    protected $table = 'hr_events';

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];
}
