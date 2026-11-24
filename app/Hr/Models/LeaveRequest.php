<?php

namespace App\Hr\Models;

class LeaveRequest extends HrModel
{
    protected $table = 'hr_leave_requests';

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'days' => 'decimal:2',
    ];

    public function type(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }
}
