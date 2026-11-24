<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Approval extends Model
{
    protected $table = 'dm_approvals';

    protected $guarded = ['id'];

    protected $casts = ['decided_at' => 'datetime', 'self_approved' => 'boolean'];

    public function requester(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'requested_by');
    }

    public function decider(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'decided_by');
    }
}
