<?php

namespace App\Services\Learning;

use App\Models\LearningRoom;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * A live-class notice ("starts at 10:00", "is live now: join") means nothing once the class is over.
 * When the room has ended, the person's own notice is closed (marked read) and rewritten:
 * "Missed class" if they never joined, "Class ended" if they did. Each person's notices are settled
 * on their own, so nobody sees anyone else's.
 */
class LiveNotificationSettler
{
    private const TYPES = ['learning.room_started', 'learning.room_starting_soon', 'learning.room_scheduled'];

    /** Settle this person's live-class notices; looks at most once a minute per person. */
    public static function settle(?User $user): void
    {
        if (! $user || ! Cache::add('live-notices-settled:'.$user->id, 1, 60)) {
            return;
        }

        $notices = $user->notifications()
            ->where(fn ($q) => collect(self::TYPES)->each(fn ($t) => $q->orWhere('data->type', $t)))
            ->latest()->limit(200)->get();
        if ($notices->isEmpty()) {
            return;
        }

        $rooms = LearningRoom::query()->whereIn('id', $notices->pluck('data.room_id')->filter()->unique())
            ->where(fn ($q) => $q->whereNotNull('ended_at')->orWhere('status', 'completed'))
            ->get(['id', 'title', 'slug'])->keyBy('id');
        if ($rooms->isEmpty()) {
            return;
        }

        $attended = DB::table('learning_room_attendances')->where('user_id', $user->id)
            ->whereIn('learning_room_id', $rooms->keys())->whereNotNull('first_joined_at')
            ->pluck('learning_room_id')->flip();

        foreach ($notices as $notice) {
            $room = $rooms[$notice->data['room_id'] ?? 0] ?? null;
            if (! $room) {
                continue;
            }
            $data = $notice->data;
            if ($attended->has($room->id)) {
                $data['type'] = 'learning.room_ended';
                $data['title'] = 'Class ended';
                $data['message'] = '"'.$room->title.'" has ended.';
            } else {
                $data['type'] = 'learning.room_missed';
                $data['title'] = 'Missed class';
                $data['message'] = 'You missed "'.$room->title.'". The class has ended.';
            }
            $data['url'] = route('learn.rooms.show', $room);

            $notice->forceFill(['data' => $data, 'read_at' => $notice->read_at ?? now()])->save();
        }
    }
}
