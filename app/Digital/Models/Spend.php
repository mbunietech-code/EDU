<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Spend extends Model
{
    protected $table = 'dm_spend';

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date', 'reconciled_at' => 'datetime', 'amount' => 'decimal:2'];

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function channel(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function approver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
