<?php

namespace App\Hr\Models;

class Delegation extends HrModel
{
    protected $table = 'hr_delegations';

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
    ];

    public function fromUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'from_user_id');
    }

    public function toUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'to_user_id');
    }
}
