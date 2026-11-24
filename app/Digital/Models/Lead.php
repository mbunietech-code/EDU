<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    protected $table = 'dm_leads';

    protected $guarded = ['id'];

    protected $casts = ['consent' => 'boolean', 'consent_at' => 'datetime', 'next_follow_up_on' => 'date', 'retain_until' => 'date', 'converted_at' => 'datetime', 'anonymised' => 'boolean', 'value' => 'decimal:2'];

    public function channel(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function assignee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'assigned_to');
    }

    public function activities(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LeadActivity::class, 'lead_id');
    }
}
