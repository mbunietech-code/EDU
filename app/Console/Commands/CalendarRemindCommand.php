<?php

namespace App\Console\Commands;

use App\Models\CalendarEvent;
use App\Models\User;
use App\Notifications\Admin\CalendarEventReminder;
use Illuminate\Console\Command;

/**
 * On the morning of an event that asked for a reminder, tell the people who can see it: only the creator
 * for a private event, every active admin for a shared one. Each event is reminded once.
 */
class CalendarRemindCommand extends Command
{
    protected $signature = 'calendar:remind';

    protected $description = 'Send today\'s calendar reminders';

    public function handle(): int
    {
        $admins = null;
        $sent = 0;

        CalendarEvent::query()->with('creator')->where('remind', true)->whereNull('reminded_at')
            ->whereDate('event_date', '<=', today())->whereDate('event_date', '>=', today()->subDay())
            ->each(function (CalendarEvent $event) use (&$admins, &$sent) {
                if ($event->visibility === 'admins') {
                    $admins ??= User::query()->where('is_admin', true)->where('is_guest', false)->where('status', 'active')->get();
                    $people = $admins;
                } else {
                    $people = collect([$event->creator])->filter(fn ($u) => $u && $u->status === 'active');
                }
                $people->each(fn (User $u) => $u->notify(new CalendarEventReminder($event)));
                $event->forceFill(['reminded_at' => now()])->save();
                $sent++;
            });

        $this->info("Reminders sent for {$sent} event(s).");

        return self::SUCCESS;
    }
}
