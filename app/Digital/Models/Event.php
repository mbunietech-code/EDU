<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    protected $table = 'dm_events';

    protected $guarded = ['id'];

    protected $casts = ['date' => 'date'];

    public function campaign(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Campaign::class, 'campaign_id');
    }
}
