<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An event waiting to be (or already) delivered to one peer system. */
class HubOutboxEvent extends Model
{
    protected $table = 'hub_outbox';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'next_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];
}
