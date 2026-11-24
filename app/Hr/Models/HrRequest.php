<?php

namespace App\Hr\Models;

class HrRequest extends HrModel
{
    protected $table = 'hr_requests';

    public function requester(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'requested_by');
    }
}
