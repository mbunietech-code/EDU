<?php

namespace App\Hr\Models;

class Contract extends HrModel
{
    protected $table = 'finance_staff_contracts';

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'probation_end_date' => 'date',
        'renewal_date' => 'date',
        'termination_date' => 'date',
        'signed_at' => 'datetime',
        'basic_salary' => 'decimal:2',
    ];

    public function staff(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Person::class, 'finance_staff_id');
    }

    public function position(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Position::class, 'finance_position_id');
    }

    public function department(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Department::class, 'finance_department_id');
    }

    public function documents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Document::class, 'contract_id');
    }
}
