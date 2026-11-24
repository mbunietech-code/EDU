<?php

namespace App\Hr\Models;

class Certificate extends HrModel
{
    protected $table = 'hr_certificates';

    protected $casts = [
        'issued_on' => 'date',
        'expires_on' => 'date',
    ];
}
