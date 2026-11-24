<?php

namespace App\Digital\Services;

use App\Digital\Models\Conversation;
use App\Digital\Models\Notification;
use App\Digital\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Navbar counters, cached briefly per user. */
class Navigator
{
    public function badges(User $user): array
    {
        return Cache::remember('dm.badges.'.$user->id, 30, fn () => [
            'approvals' => app(ApprovalService::class)->inbox($user)->count(),
            'tasks' => Task::where('assignee_id', $user->id)->whereIn('status', ['todo', 'doing', 'review'])->count(),
            'inbox' => $user->dmCan('digital.community') ? Conversation::whereIn('status', ['open', 'escalated'])->orWhere(fn ($q) => $q->where('assigned_to', $user->id)->where('status', 'assigned'))->count() : 0,
            'alerts' => Notification::where('user_id', $user->id)->whereNull('read_at')->latest('id')->take(6)->get(['id', 'title', 'severity', 'link'])
                ->map(fn ($n) => ['id' => $n->id, 'title' => $n->title, 'level' => $n->severity, 'url' => route('dm.notifications.open', $n->id)])->all(),
            'unread' => Notification::where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    public static function forget(?int $userId = null): void
    {
        Cache::forget('dm.badges.'.($userId ?? auth()->id()));
    }
}
