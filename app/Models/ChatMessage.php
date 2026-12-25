<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'conversation_id',
        'reply_to_id',
        'is_from_admin',
        'sender_id',
        'type',
        'body',
        'file_path',
        'file_name',
        'is_read',
        'read_at',
        'edited_at',
        'is_deleted',
        'is_auto',
    ];

    protected $casts = [
        'is_from_admin' => 'boolean',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'edited_at' => 'datetime',
        'is_deleted' => 'boolean',
        'is_auto' => 'boolean',
    ];

    /**
     * A broadcast is one message sent to every customer at once. It is marked as automatic but,
     * unlike the auto reply, has a staff sender. It never counts as answering a customer.
     */
    public function scopeNotBroadcast($query)
    {
        return $query->where(fn ($q) => $q->where('is_auto', false)->orWhereNull('is_auto')->orWhereNull('sender_id'));
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}