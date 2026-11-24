<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $table = 'dm_posts';

    protected $guarded = ['id'];

    protected $casts = ['channel_ids' => 'array', 'scheduled_at' => 'datetime', 'approved_at' => 'datetime', 'published_at' => 'datetime', 'self_approved' => 'boolean'];

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function asset(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function approver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'approved_by');
    }

    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PostVersion::class, 'post_id');
    }

    public function metrics(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Metric::class, 'post_id');
    }
}
