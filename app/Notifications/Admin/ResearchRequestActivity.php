<?php

namespace App\Notifications\Admin;

use App\Models\ResearchRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * The customer did something on a research work request (replied, accepted
 * or declined the quote, asked for a revision, cancelled, accepted the work),
 * or a deadline is near. Staff with research_requests.view only.
 */
class ResearchRequestActivity extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ResearchRequest $request, public string $event, public string $message)
    {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toDatabase($notifiable): array
    {
        // An instructor is never told who the student is, and gets their own page.
        $hidden = $notifiable instanceof \App\Models\User && $notifiable->supervisesResearchOnly();
        $safe = fn (string $text) => $hidden ? $this->request->hideStudent($text) : $text;

        return [
            'type' => 'research_request_admin',
            'event' => $this->event,
            'research_request_id' => $this->request->id,
            'title' => $safe($this->request->reference.' · '.$this->request->title),
            'message' => $safe($this->message),
            'url' => route($hidden ? 'admin.research-supervision.show' : 'admin.research-requests.show', $this->request->id),
        ];
    }
}
