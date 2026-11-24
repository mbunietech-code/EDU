<?php

namespace App\Digital\Models;

use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    protected $table = 'dm_conversations';

    protected $guarded = ['id'];

    protected $casts = ['tags' => 'array', 'received_at' => 'datetime', 'sla_due_at' => 'datetime', 'responded_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function channel(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id');
    }

    public function assignee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'assigned_to');
    }

    public function replies(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ConversationReply::class, 'conversation_id');
    }
}
