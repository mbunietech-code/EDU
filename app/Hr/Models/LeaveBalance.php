<?php

namespace App\Hr\Models;

class LeaveBalance extends HrModel
{
    protected $table = 'hr_leave_balances';

    protected $casts = [
        'entitled' => 'decimal:2',
        'adjusted' => 'decimal:2',
        'taken' => 'decimal:2',
    ];

    public function type(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
