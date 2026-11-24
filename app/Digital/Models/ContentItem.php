<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class ContentItem extends Model
{
    protected $table = 'dm_content_items';

    protected $guarded = ['id'];

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }

    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'owner_user_id');
    }

    public function versions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContentVersion::class, 'content_item_id');
    }
}
