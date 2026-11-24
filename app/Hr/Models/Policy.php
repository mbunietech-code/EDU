<?php

namespace App\Hr\Models;

class Policy extends HrModel
{
    protected $table = 'hr_policies';

    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PolicyVersion::class, 'policy_id')->latest('id');
    }
}
