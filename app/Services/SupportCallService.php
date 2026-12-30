<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\LearningRoomAttendance;
use App\Models\User;
use App\Services\Learning\RoomService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Staff calling a customer from the support chat: the reverse of video help. The customer's pages
 * show "Support Hub is calling" for a short while; answering takes them to the support live room.
 * A ringing call only lives in the cache; the chat keeps the record.
 */
class SupportCallService
{
    public const RING_SECONDS = 90;

    public function __construct(
        protected VideoHelpService $help,
        protected RoomService $rooms,
        protected NotificationService $notifications,
    ) {
    }

    /** Ring the customer and return the room the caller should go into. */
    public function call(Conversation $conversation, User $admin): \App\Models\LearningRoom
    {
        if ($conversation->isExternalOnly()) {
            throw ValidationException::withMessages(['call' => 'This customer only uses the VPN app and cannot be called here. Reply in the chat.']);
        }

        $room = $this->help->room();
        if (! $room || $room->isCancelled()) {
            throw ValidationException::withMessages(['call' => 'The support live room is not available. Open Studio and publish it again first.']);
        }

        // Everyone shares one support room: never ring a second customer into someone else's call.
        if ($this->anotherCustomerInside($room->id, (int) $conversation->user_id)) {
            throw ValidationException::withMessages(['call' => 'Another customer is in the support room right now. Call again when they have left.']);
        }

        $this->rooms->endIfOverdue($room);
        if (! $room->fresh()?->isLive()) {
            $this->rooms->start($room, $admin, notify: false);
        }

        Cache::put($this->key($conversation->user_id), ['room' => $room->id], self::RING_SECONDS);

        $conversation->messages()->create([
            'is_from_admin' => true,
            'sender_id' => $admin->id,
            'type' => 'text',
            'body' => 'Support Hub is calling you on video. Join here: '.$this->joinUrl($room),
        ]);
        $conversation->forceFill(['handled_by' => $admin->id, 'handled_at' => now()])->save();
        $this->notifications->notifyUserNewChatMessage($conversation);

        ActivityLog::log('support_call_started', 'Conversation', $conversation->id, ['customer' => $conversation->user_id]);

        return $room;
    }

    /** The call ringing for this customer, as the link that answers it. */
    public function ringingFor(User $user): ?string
    {
        $call = Cache::get($this->key($user->id));
        $room = $call ? $this->help->room() : null;

        return $room && $room->id === ($call['room'] ?? null) && $room->isLive() ? $this->joinUrl($room) : null;
    }

    public function stopRinging(User $user): void
    {
        Cache::forget($this->key($user->id));
    }

    private function joinUrl(\App\Models\LearningRoom $room): string
    {
        return route('learn.rooms.live', ['room' => $room, 'live' => 1]);
    }

    private function anotherCustomerInside(int $roomId, int $customerId): bool
    {
        return LearningRoomAttendance::query()
            ->where('learning_room_id', $roomId)
            ->whereNull('removed_at')
            ->where('last_seen_at', '>', now()->subMinute())
            ->where(fn ($q) => $q->whereNull('left_at')->orWhereColumn('left_at', '<', 'last_seen_at'))
            ->where('user_id', '!=', $customerId)
            ->whereHas('user', fn ($q) => $q->where('is_admin', false))
            ->exists();
    }

    private function key(int $userId): string
    {
        return 'support-call:'.$userId;
    }
}
