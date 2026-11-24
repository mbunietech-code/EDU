<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Channel extends Model
{
    protected $table = 'dm_channels';

    protected $guarded = ['id'];

    protected $casts = ['access_user_ids' => 'array', 'last_sync_at' => 'datetime'];

    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'owner_user_id');
    }

    public function metrics(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Metric::class, 'channel_id');
    }
}
