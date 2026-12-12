<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A message on a research work request: customer ↔ team. Internal notes
 * (is_internal) are staff only and are never shown or sent to the customer.
 */
class ResearchRequestMessage extends Model
{
    protected $fillable = ['research_request_id', 'user_id', 'reply_to_id', 'is_from_admin', 'is_internal', 'body'];

    protected $casts = [
        'is_from_admin' => 'boolean',
        'is_internal' => 'boolean',
        'edited_at' => 'datetime',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ResearchRequest::class, 'research_request_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The message this one answers; null when it is not a reply or that message was deleted. */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    /** One short line of this message, shown above the replies to it. */
    public function quoteText(): string
    {
        return Str::limit(trim(preg_replace('/\s+/u', ' ', (string) $this->body)) ?: 'Attachment', 120);
    }

    public function files(): HasMany
    {
        return $this->hasMany(ResearchRequestFile::class, 'message_id')->oldest('id');
    }

    /**
     * Only the sender may edit, and only from the side they wrote it on: a
     * team member's reply is not editable from the customer pages and the
     * other way round.
     */
    public function wasSentBy(User $user, bool $asStaff): bool
    {
        return (int) $this->user_id === (int) $user->id && $this->is_from_admin === $asStaff;
    }

    public function scopeForCustomer(Builder $q): Builder
    {
        return $q->where('is_internal', false);
    }
}
