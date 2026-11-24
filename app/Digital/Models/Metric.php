<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Metric extends Model
{
    protected $table = 'dm_metrics';

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function channel(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function post(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }
}
