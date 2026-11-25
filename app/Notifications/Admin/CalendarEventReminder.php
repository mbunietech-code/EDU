<?php

namespace App\Notifications\Admin;

use App\Models\CalendarEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** "Today: …": sent on the morning of a calendar event that has a reminder. */
class CalendarEventReminder extends Notification
{
    use Queueable;

    public function __construct(public CalendarEvent $event)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        $at = $this->event->timeLabel();

        return [
            'type' => 'calendar.reminder',
            'calendar_event_id' => $this->event->id,
            'title' => 'Calendar reminder',
            'message' => 'Today'.($at ? ' at '.$at : '').': '.$this->event->title,
            'url' => route('admin.calendar.index', ['month' => $this->event->event_date->format('Y-m')]),
        ];
    }
}
