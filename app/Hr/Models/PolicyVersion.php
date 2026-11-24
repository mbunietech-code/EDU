<?php

namespace App\Hr\Models;

class PolicyVersion extends HrModel
{
    protected $table = 'hr_policy_versions';

    protected $casts = [
        'effective_on' => 'date',
        'requires_ack' => 'boolean',
    ];

    public function policy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Policy::class, 'policy_id');
    }

    public function acks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PolicyAck::class, 'policy_version_id');
    }
}
