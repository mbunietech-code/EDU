<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'handled_by',
        'handled_at',
        'external_source',
        'external_id',
        'external_name',
        'external_contact',
        'external_info',
        'external_seen_at',
    ];

    protected $casts = ['handled_at' => 'datetime', 'external_seen_at' => 'datetime'];

    public const SOURCE_VPN = 'vpn';

    /** A staff member counts as "serving" a customer for this long after their last reply. */
    public const HANDLER_MINUTES = 10;

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** The staff member who replied within the last HANDLER_MINUTES, if any. */
    public function activeHandler(): ?User
    {
        if (! $this->handled_by || ! $this->handled_at || $this->handled_at->lt(now()->subMinutes(self::HANDLER_MINUTES))) {
            return null;
        }

        return $this->handler;
    }

    /**
     * The customer. A VPN customer with no EduHub account gets a stand-in that
     * is never saved, so the inbox shows their name and contact like any other.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withDefault(function (User $user, self $conversation) {
            $user->forceFill([
                'name' => $conversation->external_name ?: $conversation->external_contact
                    ?: 'VPN customer #'.$conversation->external_id,
                'email' => $conversation->external_contact,
                'last_seen_at' => $conversation->external_seen_at,
            ]);
        });
    }

    /** True for a customer who only exists outside EduHub. */
    public function isExternalOnly(): bool
    {
        return $this->user_id === null;
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class)->latestOfMany();
    }

    /** The latest message of the actual conversation, ignoring broadcasts. */
    public function latestDirectMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class)->ofMany(['id' => 'max'], fn ($q) => $q->notBroadcast());
    }

    public const INBOX_STATUSES = ['all', 'unread', 'awaiting', 'replied', 'online'];

    public const INBOX_PERIODS = ['today', '7d', '30d'];

    /**
     * Admin inbox: real customers only, narrowed by a search (name, email or
     * message text) and a period (had a message since). Used by the web
     * Chats page and the app's admin API so both filter the same way.
     */
    public function scopeAdminInbox(Builder $query, ?string $search = null, ?string $period = null): Builder
    {
        $search = trim((string) $search);
        $since = match ($period) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(7),
            '30d' => now()->subDays(30),
            default => null,
        };

        return $query
            ->where(fn ($q) => $q
                ->whereHas('user', fn ($u) => $u->realUsers())
                // Opening the app's Help tab alone does not put a VPN customer in the inbox.
                ->orWhere(fn ($x) => $x->whereNull('user_id')->whereNotNull('external_source')->whereHas('messages')))
            // A conversation holding nothing but broadcasts stays out of the inbox until someone writes.
            ->where(fn ($q) => $q->whereDoesntHave('messages')->orWhereHas('messages', fn ($m) => $m->notBroadcast()))
            ->when($search !== '', fn ($q) => $q->where(fn ($outer) => $outer
                ->whereHas('user', fn ($u) => $u->where(fn ($inner) => $inner
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")))
                ->orWhere('external_name', 'like', "%{$search}%")
                ->orWhere('external_contact', 'like', "%{$search}%")
                ->orWhereHas('messages', fn ($m) => $m->where('body', 'like', "%{$search}%"))))
            ->when($since, fn ($q) => $q->whereHas('messages', fn ($m) => $m->where('created_at', '>=', $since)));
    }

    /** One inbox tab: unread, awaiting (customer spoke last), replied (we spoke last) or online. */
    public function scopeInboxStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'unread' => $query->whereHas('messages', fn ($q) => $q->where('is_from_admin', false)->where('is_read', false)),
            'awaiting' => $query->whereHas('latestDirectMessage', fn ($q) => $q->where('is_from_admin', false)),
            'replied' => $query->whereHas('latestDirectMessage', fn ($q) => $q->where('is_from_admin', true)),
            'online' => $query->where(fn ($q) => $q
                ->whereHas('user', fn ($u) => $u->where('last_seen_at', '>', now()->subMinutes(2)))
                ->orWhere('external_seen_at', '>', now()->subMinutes(2))),
            default => $query,
        };
    }

    /** How many conversations each inbox tab holds for the given search and period. */
    public static function inboxCounts(?string $search = null, ?string $period = null): array
    {
        $counts = [];
        foreach (self::INBOX_STATUSES as $status) {
            $counts[$status] = self::query()->adminInbox($search, $period)->inboxStatus($status)->count();
        }

        return $counts;
    }
}