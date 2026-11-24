<?php

namespace App\Hr\Models;

class Goal extends HrModel
{
    protected $table = 'hr_goals';

    protected $casts = [
        'due_on' => 'date',
    ];

    public function cycle(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'cycle_id');
    }
}
