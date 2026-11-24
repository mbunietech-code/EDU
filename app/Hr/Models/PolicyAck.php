<?php

namespace App\Hr\Models;

class PolicyAck extends HrModel
{
    protected $table = 'hr_policy_acks';

    protected $casts = [
        'acknowledged_at' => 'datetime',
    ];
}
