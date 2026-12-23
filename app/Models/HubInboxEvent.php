<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An event received from a peer system; event_id makes delivery idempotent. */
class HubInboxEvent extends Model
{
    protected $table = 'hub_inbox';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'processed_at' => 'datetime',
    ];

    /** @return array<string,mixed> */
    public function data(): array
    {
        return $this->payload['data'] ?? [];
    }
}
