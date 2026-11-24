<?php

namespace App\Hr\Models;

class CaseNote extends HrModel
{
    protected $table = 'hr_case_notes';

    protected $casts = [
        'note' => 'encrypted',
    ];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
