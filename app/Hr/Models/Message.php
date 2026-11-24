<?php

namespace App\Hr\Models;

class Message extends HrModel
{
    protected $table = 'hr_messages';

    protected $casts = [
        'read_at' => 'datetime',
    ];

    public function sender(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'from_user_id');
    }

    public function recipient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'to_user_id');
    }
}
