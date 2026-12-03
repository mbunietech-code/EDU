<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RemoteSupportSession extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ALLOWED = 'allowed';
    public const STATUS_ENDED = 'ended';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'conversation_id',
        'user_id',
        'admin_id',
        'token',
        'code',
        'status',
        'provider',
        'expires_at',
        'consented_at',
        'consent_ip',
        'consent_user_agent',
        'ended_at',
        'ended_by',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'consented_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RemoteSupportEvent::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_ALLOWED], true)
            && ! $this->hasExpired();
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Close a session that is past its time, recording why. */
    public function expireIfNeeded(): void
    {
        if (in_array($this->status, [self::STATUS_PENDING, self::STATUS_ALLOWED], true) && $this->hasExpired()) {
            $this->update(['status' => self::STATUS_EXPIRED, 'ended_at' => now()]);
            $this->recordEvent('expired');
            ActivityLog::log('remote_support.expired', 'remote_support_session', $this->id, [
                'admin_id' => $this->admin_id,
                'customer_id' => $this->user_id,
            ]);
        }
    }

    public function recordEvent(string $event, ?int $actorId = null, array $meta = []): RemoteSupportEvent
    {
        return $this->events()->create([
            'actor_id' => $actorId ?? auth()->id(),
            'event' => $event,
            'ip' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'meta' => $meta ?: null,
        ]);
    }

    public function statusLabel(): string
    {
        return [
            self::STATUS_PENDING => 'Waiting for customer',
            self::STATUS_ALLOWED => 'Customer allowed',
            self::STATUS_ENDED => 'Ended',
            self::STATUS_EXPIRED => 'Expired',
        ][$this->status] ?? ucfirst($this->status);
    }

    public function statusClasses(): string
    {
        return [
            self::STATUS_PENDING => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            self::STATUS_ALLOWED => 'bg-green-50 text-green-700 ring-green-600/20',
            self::STATUS_ENDED => 'bg-gray-100 text-gray-600 ring-gray-500/20',
            self::STATUS_EXPIRED => 'bg-red-50 text-red-700 ring-red-600/20',
        ][$this->status] ?? 'bg-gray-100 text-gray-600 ring-gray-500/20';
    }

    /** Latest session for a conversation, expiring it on read when its time is up. */
    public static function latestForConversation(int $conversationId): ?self
    {
        $session = static::query()
            ->where('conversation_id', $conversationId)
            ->latest('id')
            ->first();

        $session?->expireIfNeeded();

        return $session;
    }
}
