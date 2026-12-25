<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends the customer a short automatic message when their chat message has
 * gone unanswered for a while. Free and rule-based — no external AI service.
 *
 * Rules, per conversation:
 *  - the customer's latest (non-deleted) message is older than the configured
 *    number of minutes, but not older than 24h (so switching this on never
 *    blasts old, forgotten chats);
 *  - nobody — human or automatic — has replied since it;
 *  - only ONE automatic reply per waiting stretch: after an auto-reply, the
 *    customer writing again does not trigger another until a person answers.
 *
 * The message is always in English, the platform's main language, whatever
 * language the customer wrote in.
 *
 * Runs from the scheduler, and also when the customer's chat is opened or
 * polled, because shared hosting may have no cron. It must never break chat,
 * so every failure is swallowed.
 */
class AutoReplyService
{
    public const DEFAULT_MINUTES = 10;
    public const DEFAULT_MESSAGE = "Hello {name}, thank you for your message. Our team is running a little late in replying. We'll get back to you as soon as possible. Thank you for your patience.";
    private const MAX_AGE_HOURS = 24;

    public function __construct(private NotificationService $notifications)
    {
    }

    /** The master switch in config/chat.php; while it is off nothing is sent. */
    public static function available(): bool
    {
        return (bool) config('chat.auto_reply_available', false);
    }

    public function enabled(): bool
    {
        return self::available() && (string) Setting::get('autoreply_enabled', '1') === '1';
    }

    public function minutes(): int
    {
        return max(1, (int) Setting::get('autoreply_minutes', self::DEFAULT_MINUTES));
    }

    /** Validation for the settings form (web) and the app. */
    public const RULES = [
        'minutes' => ['required', 'integer', 'min:1', 'max:1440'],
        'message' => ['required', 'string', 'max:1000'],
    ];

    /** Save the settings and log who changed them. */
    public function save(bool $enabled, int $minutes, string $message): void
    {
        Setting::set('autoreply_enabled', $enabled ? '1' : '0', 'string', 'autoreply');
        Setting::set('autoreply_minutes', (string) $minutes, 'integer', 'autoreply');
        Setting::set('autoreply_message_en', $message, 'string', 'autoreply');

        \App\Models\ActivityLog::log('chat_auto_reply_updated', 'Setting', null, [
            'enabled' => $enabled,
            'minutes' => $minutes,
        ]);
    }

    /** Kept in autoreply_message_en; the old Swahili autoreply_message setting is no longer used. */
    public function messageTemplate(): string
    {
        $message = trim((string) Setting::get('autoreply_message_en', ''));

        return $message !== '' ? $message : self::DEFAULT_MESSAGE;
    }

    /**
     * Check every conversation waiting on a reply; returns how many auto-replies were sent.
     */
    public function processAll(): int
    {
        if (! $this->enabled()) {
            return 0;
        }

        $sent = 0;

        Conversation::whereHas('messages', fn ($q) => $q
            ->where('is_from_admin', false)
            ->where('is_deleted', false)
            ->whereBetween('created_at', [now()->subHours(self::MAX_AGE_HOURS), now()->subMinutes($this->minutes())])
        )->each(function (Conversation $conversation) use (&$sent) {
            if ($this->processConversation($conversation)) {
                $sent++;
            }
        });

        return $sent;
    }

    public function processConversation(Conversation $conversation): bool
    {
        try {
            if (! $this->enabled()) {
                return false;
            }

            $message = DB::transaction(function () use ($conversation) {
                // Lock the row so the scheduler and a polling customer can't both send.
                $locked = Conversation::whereKey($conversation->id)->lockForUpdate()->first();
                $waitingOn = $locked ? $this->waitingOn($locked) : null;
                if (! $waitingOn) {
                    return null;
                }

                $locked->loadMissing('user');
                $body = str_replace('{name}', $locked->user?->name ?? '', $this->messageTemplate());

                $message = $locked->messages()->create([
                    'is_from_admin' => true,
                    'is_auto' => true,
                    'type' => 'text',
                    'body' => trim($body),
                ]);
                $locked->touch();

                return $message;
            });

            if (! $message) {
                return false;
            }

            $this->notifications->notifyUserNewChatMessage($conversation);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /**
     * The customer message still waiting for an answer, or null when no
     * auto-reply is due.
     */
    private function waitingOn(Conversation $conversation): ?\App\Models\ChatMessage
    {
        $lastCustomer = $conversation->messages()
            ->where('is_from_admin', false)
            ->where('is_deleted', false)
            ->latest('id')
            ->first();

        if (! $lastCustomer
            || $lastCustomer->created_at->gt(now()->subMinutes($this->minutes()))
            || $lastCustomer->created_at->lt(now()->subHours(self::MAX_AGE_HOURS))) {
            return null;
        }

        // "Sawa", "asante", a thumbs up: the customer is done, nothing to answer.
        if (! \App\Support\NeedsReply::check($lastCustomer->body, (string) ($lastCustomer->type ?? 'text'))) {
            return null;
        }

        // Someone (a person or an earlier auto-reply) already answered it.
        if ($conversation->messages()->notBroadcast()->where('is_from_admin', true)->where('id', '>', $lastCustomer->id)->exists()) {
            return null;
        }

        // Only one auto-reply until a person actually responds.
        $lastHuman = (int) $conversation->messages()->where('is_from_admin', true)->where('is_auto', false)->max('id');

        return $conversation->messages()->notBroadcast()->where('is_auto', true)->where('id', '>', $lastHuman)->exists()
            ? null
            : $lastCustomer;
    }
}
