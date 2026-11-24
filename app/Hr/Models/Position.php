<?php

namespace App\Hr\Models;

class Position extends HrModel
{
    protected $table = 'finance_positions';

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function reportsTo(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Position::class, 'reports_to_position_id');
    }
}
