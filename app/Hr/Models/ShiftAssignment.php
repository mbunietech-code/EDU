<?php

namespace App\Hr\Models;

class ShiftAssignment extends HrModel
{
    protected $table = 'hr_shift_assignments';

    protected $casts = [
        'date' => 'date',
    ];

    public function template(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ShiftTemplate::class, 'shift_template_id');
    }
}
