<?php

namespace App\Services;

use App\Models\ContactMessage;
use App\Models\ErrorLog;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Research;
use App\Models\User;
use App\Models\VideoHelpRequest;
use App\Notifications\Admin\AccountUnavailable;
use App\Notifications\Admin\AssetExpiring;
use App\Notifications\Admin\CalendarEventReminder;
use App\Notifications\Admin\ErrorOccurred;
use App\Notifications\Admin\ExpiringSubscription;
use App\Notifications\Admin\NewContactMessage;
use App\Notifications\Admin\NewOrder;
use App\Notifications\Admin\NewPaymentProof;
use App\Notifications\Admin\NewResearchRequest;
use App\Notifications\Admin\OnlinePaymentReceived;
use App\Notifications\Admin\ResearchRequestActivity;
use App\Notifications\Admin\ResearchSubmitted;
use App\Notifications\Admin\TaskAssigned;
use App\Notifications\Admin\TaskDueReminder;
use App\Notifications\Admin\TaskUpdated;
use App\Notifications\Admin\VideoHelpCalling;
use App\Notifications\Admin\VideoHelpMissed;
use App\Notifications\ChatMessageReceived;
use App\Notifications\Learning\InstructorAccessGranted;
use App\Notifications\Learning\LiveSessionCancelled;
use App\Notifications\Learning\LiveSessionScheduled;
use App\Notifications\Learning\LiveSessionStarted;
use App\Notifications\Learning\LiveSessionStartingSoon;
use App\Notifications\Learning\NewCourseAvailable;
use App\Notifications\Learning\NewVideoLesson;
use App\Notifications\Learning\RecordingReady;
use App\Notifications\Learning\RoomAnnouncement;
use App\Notifications\User\AccessRevoked;
use App\Notifications\User\OrderCreated;
use App\Notifications\User\PaymentApproved;
use App\Notifications\User\PaymentReceipt;
use App\Notifications\User\PaymentRejected;
use App\Notifications\User\PaymentSubmitted;
use App\Notifications\User\ResearchRequestUpdated;
use App\Notifications\User\ResearchReviewed;
use App\Notifications\User\SoftwareDelivered;
use App\Notifications\User\SubscriptionActivated;
use App\Notifications\User\SubscriptionExpired;
use App\Notifications\User\ToolKeyDelivered;
use App\Support\AdminNotifications;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Seeing the thing is seeing its notification, however it was reached (web page, app, or acting on
 * it). A customer's view reads only their own notices. A staff view reads that record's alerts for
 * every admin: once one of the team has looked, the others no longer have it waiting. Rows are only
 * marked read, never deleted.
 */
class NotificationSeen
{
    /** Alerts meant for one person in particular: reading mine never reads a colleague's. */
    private const PERSONAL = [TaskAssigned::class, TaskDueReminder::class, TaskUpdated::class, CalendarEventReminder::class];

    /**
     * News that asks nothing of the reader: it closes by itself a day after it arrived. Everything
     * not listed here (payments to check or redo, new orders, requests, messages, errors, tasks,
     * renewal warnings…) stays until it is seen or dealt with.
     */
    private const NEWS = [
        TaskUpdated::class, CalendarEventReminder::class, ExpiringSubscription::class,
        OrderCreated::class, PaymentSubmitted::class, PaymentApproved::class, PaymentReceipt::class,
        SoftwareDelivered::class, ToolKeyDelivered::class,
        SubscriptionActivated::class, SubscriptionExpired::class, AccessRevoked::class,
        NewCourseAvailable::class, NewVideoLesson::class, RecordingReady::class, RoomAnnouncement::class,
        InstructorAccessGranted::class, LiveSessionCancelled::class,
    ];

    public const NEWS_HOURS = 24;

    /** Controller action => [what is being looked at, route parameter holding it (null: a list page)]. */
    public const ACTIONS = [
        // Staff, website
        'App\Http\Controllers\Admin\PaymentController@show' => ['staff.payment', 'payment'],
        'App\Http\Controllers\Admin\PaymentController@approve' => ['staff.payment', 'payment'],
        'App\Http\Controllers\Admin\PaymentController@reject' => ['staff.payment', 'payment'],
        'App\Http\Controllers\Admin\OrderController@show' => ['staff.order', 'order'],
        'App\Http\Controllers\Admin\OrderController@reject' => ['staff.order', 'order'],
        'App\Http\Controllers\Admin\ContactMessageController@show' => ['staff.contact', 'contactMessage'],
        'App\Http\Controllers\Admin\SubscriptionController@show' => ['staff.subscription', 'subscription'],
        'App\Http\Controllers\Admin\ErrorLogController@show' => ['staff.error', 'errorLog'],
        'App\Http\Controllers\Admin\ErrorLogController@resolve' => ['staff.error', 'errorLog'],
        'App\Http\Controllers\Admin\ResearchController@show' => ['staff.research', 'research'],
        'App\Http\Controllers\Admin\ResearchController@approve' => ['staff.research', 'research'],
        'App\Http\Controllers\Admin\ResearchController@reject' => ['staff.research', 'research'],
        'App\Http\Controllers\Admin\ResearchController@requestChanges' => ['staff.research', 'research'],
        'App\Http\Controllers\Admin\ResearchRequestController@show' => ['staff.research_request', 'researchRequest'],
        'App\Http\Controllers\Admin\ResearchSupervisionController@show' => ['staff.research_request', 'researchRequest'],
        'App\Http\Controllers\Admin\AccountController@index' => ['staff.accounts', null],
        'App\Http\Controllers\Admin\CompanyAssetController@index' => ['staff.assets', null],
        'App\Http\Controllers\Admin\VideoHelpController@index' => ['staff.video_help', null],
        // Staff, MHub app
        'App\Http\Controllers\Api\Admin\PaymentController@show' => ['staff.payment', 'payment'],
        'App\Http\Controllers\Api\Admin\PaymentController@approve' => ['staff.payment', 'payment'],
        'App\Http\Controllers\Api\Admin\PaymentController@reject' => ['staff.payment', 'payment'],
        'App\Http\Controllers\Api\Admin\OrderController@show' => ['staff.order', 'order'],
        'App\Http\Controllers\Api\Admin\OrderController@reject' => ['staff.order', 'order'],
        'App\Http\Controllers\Api\Admin\SystemController@contactMessage' => ['staff.contact', 'contactMessage'],
        'App\Http\Controllers\Api\Admin\SystemController@subscription' => ['staff.subscription', 'subscription'],
        'App\Http\Controllers\Api\Admin\SystemController@errorLog' => ['staff.error', 'errorLog'],
        'App\Http\Controllers\Api\Admin\SystemController@resolveError' => ['staff.error', 'errorLog'],
        'App\Http\Controllers\Api\Admin\ResearchReviewController@show' => ['staff.research', 'research'],
        'App\Http\Controllers\Api\Admin\ResearchReviewController@approve' => ['staff.research', 'research'],
        'App\Http\Controllers\Api\Admin\ResearchReviewController@reject' => ['staff.research', 'research'],
        'App\Http\Controllers\Api\Admin\ResearchReviewController@requestChanges' => ['staff.research', 'research'],
        'App\Http\Controllers\Api\Admin\AccountController@index' => ['staff.accounts', null],
        'App\Http\Controllers\Api\Admin\CompanyAssetController@index' => ['staff.assets', null],
        // Customers, website and app (their own only)
        'App\Http\Controllers\User\OrderController@show' => ['my.order', 'order'],
        'App\Http\Controllers\User\PaymentController@show' => ['my.payment', 'payment'],
        'App\Http\Controllers\User\SubscriptionController@show' => ['my.subscription', 'subscription'],
        'App\Http\Controllers\User\ResearchRequestController@show' => ['my.research_request', 'researchRequest'],
        'App\Http\Controllers\Research\ContributorController@edit' => ['my.research', 'research'],
        'App\Http\Controllers\Api\OrderController@show' => ['my.order', 'order'],
        'App\Http\Controllers\Api\PaymentController@show' => ['my.payment', 'payment'],
        'App\Http\Controllers\Api\SubscriptionController@show' => ['my.subscription', 'subscription'],
        'App\Http\Controllers\Api\ResearchRequestController@show' => ['my.research_request', 'researchRequest'],
        'App\Http\Controllers\Api\ResearchAuthorController@show' => ['my.research', 'research'],
    ];

    public function saw(User $viewer, string $action, mixed $record = null): void
    {
        [$subject, $param] = self::ACTIONS[$action] ?? [null, null];
        if ($subject === null) {
            return;
        }

        $id = $record instanceof Model ? (int) $record->getKey() : (int) $record;
        if ($param !== null && $id <= 0) {
            return;
        }

        if (str_starts_with($subject, 'my.')) {
            $this->readOwn($viewer, $subject, $id);

            return;
        }

        if (! $viewer->is_admin) {
            return;
        }

        match ($subject) {
            'staff.payment' => $this->payment($viewer, $id),
            'staff.order' => $this->readTeam($viewer, [NewOrder::class, OnlinePaymentReceived::class], 'order_id', $id),
            'staff.contact' => $this->readTeam($viewer, [NewContactMessage::class], 'contact_message_id', $id),
            'staff.subscription' => $this->readTeam($viewer, [ExpiringSubscription::class], 'subscription_id', $id),
            'staff.error' => $this->readTeam($viewer, [ErrorOccurred::class], 'error_log_id', $id),
            'staff.research' => $this->readTeam($viewer, [ResearchSubmitted::class], 'research_id', $id),
            'staff.research_request' => $this->readTeam($viewer, [NewResearchRequest::class, ResearchRequestActivity::class], 'research_request_id', $id),
            'staff.accounts' => $this->readTeam($viewer, [AccountUnavailable::class]),
            'staff.assets' => $this->readTeam($viewer, [AssetExpiring::class]),
            'staff.video_help' => $this->readTeam($viewer, [VideoHelpCalling::class, VideoHelpMissed::class]),
        };
    }

    /**
     * One admin has seen this alert: the colleagues' copies of the very same one (same type and
     * words, sent within a couple of minutes) are seen too.
     */
    public function shareWithTeam(DatabaseNotification $notification, User $viewer): void
    {
        $type = $notification->type;
        if (! $viewer->is_admin || in_array($type, self::PERSONAL, true)
            || ! (str_starts_with($type, 'App\Notifications\Admin\\') || $type === ChatMessageReceived::class)) {
            return;
        }

        try {
            DatabaseNotification::query()
                ->whereNull('read_at')
                ->where('type', $type)
                ->where('data', $notification->getRawOriginal('data'))
                ->where('id', '!=', $notification->id)
                ->where('notifiable_type', User::class)
                ->whereBetween('created_at', [$notification->created_at->copy()->subMinutes(2), $notification->created_at->copy()->addMinutes(2)])
                ->whereIn('notifiable_id', $this->adminIds())
                ->update(['read_at' => now()]);
        } catch (\Throwable $e) {
            report($e); // the person's own mark-as-read must never fail because of this
        }
    }

    /** A call that is no longer ringing: "… is calling" means nothing any more, for anyone. */
    public function callOver(VideoHelpRequest $call): void
    {
        try {
            DatabaseNotification::query()->whereNull('read_at')->where('type', VideoHelpCalling::class)
                ->where('data->video_help_request_id', (int) $call->id)->update(['read_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Staff alerts whose matter has been dealt with by any road (another screen, an automatic
     * approval, a deletion) are read for everyone. Runs on a schedule, and catches up old ones.
     * Returns how many rows were closed.
     */
    public function settleHandled(): int
    {
        // type => [data key, query for the records that STILL need someone]
        $open = [
            NewPaymentProof::class => ['payment_id', fn () => Payment::query()->where('status', 'pending')],
            NewOrder::class => ['order_id', fn () => Order::query()->where('status', 'pending')],
            NewContactMessage::class => ['contact_message_id', fn () => ContactMessage::query()->where('is_read', false)],
            ErrorOccurred::class => ['error_log_id', fn () => ErrorLog::query()->whereNull('resolved_at')],
            ResearchSubmitted::class => ['research_id', fn () => Research::query()->where('status', 'submitted')],
            VideoHelpCalling::class => ['video_help_request_id', fn () => VideoHelpRequest::query()->where('status', VideoHelpRequest::RINGING)],
        ];

        $closed = 0;
        foreach ($open as $type => [$key, $stillOpen]) {
            try {
                DatabaseNotification::query()->whereNull('read_at')->where('type', $type)
                    ->select(['id', 'data'])->orderBy('id')
                    ->chunkById(500, function ($rows) use ($key, $stillOpen, &$closed) {
                        $ids = $rows->map(fn ($n) => (int) ($n->data[$key] ?? 0))->filter()->unique()->values();
                        $waiting = $stillOpen()->whereKey($ids)->pluck('id')->map(fn ($id) => (int) $id)->flip();
                        $done = $rows->filter(fn ($n) => ($id = (int) ($n->data[$key] ?? 0)) && ! $waiting->has($id));
                        if ($done->isNotEmpty()) {
                            $closed += DatabaseNotification::query()->whereKey($done->pluck('id')->all())->update(['read_at' => now()]);
                        }
                    });
            } catch (\Throwable $e) {
                report($e); // e.g. a table whose alter has not been applied yet
            }
        }

        return $closed;
    }

    /** Closes news older than a day. Rows are kept under "Seen". Returns how many were closed. */
    public function closeOldNews(): int
    {
        $old = fn () => DatabaseNotification::query()->whereNull('read_at')
            ->where('updated_at', '<=', now()->subHours(self::NEWS_HOURS));

        $closed = $old()->whereIn('type', self::NEWS)->update(['read_at' => now()]);

        // A research request: progress is news; a price, a message or a file waits for the customer.
        $closed += $old()->where('type', ResearchRequestUpdated::class)
            ->whereIn('data->event', ['stage', 'cancelled', 'reopened'])->update(['read_at' => now()]);

        // A review asking for changes waits for the author; approved or rejected is news.
        $closed += $old()->where('type', ResearchReviewed::class)
            ->where('data->action', '!=', 'changes_requested')->update(['read_at' => now()]);

        // Class reminders are settled when the class ends (LiveNotificationSettler rewrites them,
        // which restarts the day); closing them earlier would lose the "Missed class".
        $closed += $old()->whereIn('type', [LiveSessionScheduled::class, LiveSessionStartingSoon::class, LiveSessionStarted::class])
            ->where('data->type', 'learning.room_missed')->update(['read_at' => now()]);

        return $closed;
    }

    /** The payment page also answers the order's own "new order" alert. */
    private function payment(User $viewer, int $id): void
    {
        $this->readTeam($viewer, [NewPaymentProof::class, OnlinePaymentReceived::class], 'payment_id', $id);

        if ($orderId = (int) Payment::query()->whereKey($id)->value('order_id')) {
            $this->readTeam($viewer, [NewOrder::class], 'order_id', $orderId);
        }
    }

    private function readOwn(User $viewer, string $subject, int $id): void
    {
        $payments = [PaymentSubmitted::class, PaymentApproved::class, PaymentRejected::class, PaymentReceipt::class];

        match ($subject) {
            'my.order' => [
                $this->own($viewer, [OrderCreated::class, SoftwareDelivered::class, ToolKeyDelivered::class], 'order_id', [$id]),
                // The order page shows how its payments went.
                $this->own($viewer, $payments, 'payment_id', Payment::query()->where('order_id', $id)->pluck('id')->all()),
            ],
            'my.payment' => $this->own($viewer, $payments, 'payment_id', [$id]),
            // Every notice about this subscription carries its id, whatever its type.
            'my.subscription' => $this->own($viewer, null, 'subscription_id', [$id]),
            'my.research_request' => $this->own($viewer, [ResearchRequestUpdated::class], 'research_request_id', [$id]),
            'my.research' => $this->own($viewer, [ResearchReviewed::class], 'research_id', [$id]),
        };
    }

    private function own(User $viewer, ?array $types, string $key, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $viewer->unreadNotifications()
            ->when($types, fn ($q) => $q->whereIn('type', $types))
            ->where(fn ($q) => collect($ids)->each(fn ($id) => $q->orWhere('data->'.$key, (int) $id)))
            ->update(['read_at' => now()]);
    }

    /**
     * The viewer's own alerts about this, and every colleague's when the viewer is allowed to see
     * that kind of alert (a page they were refused clears nothing for the others).
     */
    private function readTeam(User $viewer, array $types, ?string $key = null, int $id = 0): void
    {
        $hidden = AdminNotifications::hiddenFor($viewer);

        foreach ($types as $type) {
            $forTeam = ! in_array($type, $hidden, true) && match (true) {
                $type === AssetExpiring::class => $viewer->hasPermission('assets.view'),
                in_array($type, [VideoHelpCalling::class, VideoHelpMissed::class], true) => VideoHelpService::canAnswer($viewer),
                // An instructor sees only their side of a request, not what waits for a coordinator.
                in_array($type, [NewResearchRequest::class, ResearchRequestActivity::class], true) => ! $viewer->supervisesResearchOnly(),
                default => true,
            };

            DatabaseNotification::query()
                ->whereNull('read_at')
                ->where('type', $type)
                ->where('notifiable_type', User::class)
                ->whereIn('notifiable_id', $forTeam ? $this->adminIds() : [$viewer->id])
                ->when($key, fn ($q) => $q->where('data->'.$key, $id))
                ->update(['read_at' => now()]);
        }
    }

    private function adminIds()
    {
        return User::query()->where('is_admin', true)->select('id');
    }
}
