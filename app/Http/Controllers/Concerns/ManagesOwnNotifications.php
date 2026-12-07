<?php

namespace App\Http\Controllers\Concerns;

use App\Support\NotificationTarget;
use Illuminate\Http\Request;

/**
 * The signed-in person's own notifications, the same for staff and customers.
 * Once seen (opened, or marked read) a notification leaves the list and the
 * bell. It stays stored, and can still be looked up under "Seen".
 */
trait ManagesOwnNotifications
{
    /** "admin" or "user": which side's views and routes to use. */
    abstract protected function side(): string;

    abstract protected function perPage(): int;

    public function index(Request $request)
    {
        $showSeen = $request->query('show') === 'seen';
        $query = $showSeen
            ? $request->user()->readNotifications()
            : $request->user()->unreadNotifications();

        $notifications = $query->latest()->paginate($this->perPage())->withQueryString();

        return view($this->side().'.notifications.index', [
            'notifications' => $notifications,
            'showSeen' => $showSeen,
            'hasAny' => $request->user()->notifications()->exists(),
        ]);
    }

    /** Clicking a notification: it counts as seen, then on to the page it is about. */
    public function open(Request $request, string $notificationId)
    {
        $notification = $request->user()->notifications()->findOrFail($notificationId);
        $notification->markAsRead();
        $this->markTeamCopiesRead($notification);

        $url = NotificationTarget::url($notification, $request->user());
        if ($url !== null) {
            return redirect()->to($url);
        }

        // No page of its own: show what it said on the list it has just left.
        return redirect()->route($this->side().'.notifications.index')
            ->with('success', $notification->data['message'] ?? 'Notification');
    }

    public function markAsRead(Request $request, string $notificationId)
    {
        $notification = $request->user()->notifications()->findOrFail($notificationId);
        $notification->markAsRead();
        $this->markTeamCopiesRead($notification);

        return back();
    }

    public function markAllAsRead(Request $request)
    {
        $unread = $request->user()->unreadNotifications()->limit(500)->get();
        $unread->markAsRead();
        $unread->each(fn ($n) => $this->markTeamCopiesRead($n));

        return back()->with('success', 'All notifications marked as read.');
    }

    /**
     * Staff alerts go to every team member as separate copies. When one person has seen it,
     * the same alert (same type and text, sent within a couple of minutes) counts as seen for the other admins too.
     * Customers never share notifications.
     */
    protected function markTeamCopiesRead(\Illuminate\Notifications\DatabaseNotification $notification): void
    {
        if ($this->side() !== 'admin') {
            return;
        }

        try {
            \Illuminate\Notifications\DatabaseNotification::query()
                ->whereNull('read_at')
                ->where('type', $notification->type)
                ->where('data', $notification->getRawOriginal('data'))
                ->where('id', '!=', $notification->id)
                ->where('notifiable_type', $notification->notifiable_type)
                ->where('notifiable_id', '!=', $notification->notifiable_id)
                ->whereBetween('created_at', [$notification->created_at->copy()->subMinutes(2), $notification->created_at->copy()->addMinutes(2)])
                ->whereIn('notifiable_id', \App\Models\User::where('is_admin', true)->select('id'))
                ->update(['read_at' => now()]);
        } catch (\Throwable $e) {
            report($e); // the person's own mark-as-read must never fail because of this
        }
    }

    public function destroy(Request $request, string $notificationId)
    {
        $request->user()->notifications()->findOrFail($notificationId)->delete();

        return back()->with('success', 'Notification deleted.');
    }

    public function destroyAll(Request $request)
    {
        $request->user()->notifications()->delete();

        return back()->with('success', 'All notifications deleted.');
    }
}
