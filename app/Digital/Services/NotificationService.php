<?php

namespace App\Digital\Services;

use App\Digital\Models\Notification;
use App\Digital\Models\NotificationPref;
use App\Models\User;
use Illuminate\Support\Collection;

/** In-app notifications only (no email/SMS from the local build). Respects per-user preferences. */
class NotificationService
{
    public const TYPES = [
        'approval' => 'Approvals waiting for me', 'decision' => 'Decisions on my work', 'publish_failure' => 'Scheduled post failures',
        'task' => 'Tasks assigned to me', 'lead' => 'Leads assigned to me', 'community' => 'Escalated audience messages',
        'finance' => 'Finance replies on budget requests', 'license' => 'Asset licences expiring',
    ];

    /** @param  int|iterable<int>|User|Collection  $to */
    public function notify($to, string $type, string $title, ?string $link = null, string $severity = 'info', ?string $body = null): int
    {
        $ids = collect($to instanceof User ? [$to->id] : (is_int($to) ? [$to] : $to))->map(fn ($u) => $u instanceof User ? $u->id : (int) $u)->filter()->unique();
        $off = NotificationPref::whereIn('user_id', $ids)->where('type', $type)->where('enabled', false)->pluck('user_id')->all();
        $n = 0;
        foreach ($ids->diff($off) as $id) {
            // Critical alerts are never silenced (p.18: no silent loss).
            Notification::create(['user_id' => $id, 'type' => $type, 'severity' => $severity, 'title' => mb_substr($title, 0, 200), 'body' => $body, 'link' => $link]);
            $n++;
        }
        if ($severity === 'critical') {
            foreach ($ids->intersect($off) as $id) {
                Notification::create(['user_id' => $id, 'type' => $type, 'severity' => $severity, 'title' => mb_substr($title, 0, 200), 'body' => $body, 'link' => $link]);
                $n++;
            }
        }

        return $n;
    }

    /** Users holding a permission (super admins excluded unless no one else holds it). */
    public function holders(string $permission): Collection
    {
        $all = User::query()->where(fn ($q) => $q->whereNull('status')->orWhere('status', 'active'))->get();
        $holders = $all->filter(fn (User $u) => ! $u->isSuperAdmin() && $u->dmCan($permission))->values();

        return $holders->isNotEmpty() ? $holders : $all->filter->isSuperAdmin()->values();
    }
}
