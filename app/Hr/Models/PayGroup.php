<?php

namespace App\Hr\Models;

class PayGroup extends HrModel
{
    protected $table = 'hr_pay_groups';

    protected $casts = [
        'worker_types' => 'array',
        'statutory' => 'boolean',
    ];

    public function members(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Person::class, 'pay_group_id');
    }
}
