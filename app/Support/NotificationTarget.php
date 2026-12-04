<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\Admin\AccountUnavailable;
use App\Notifications\Admin\ErrorOccurred;
use App\Notifications\Admin\ExpiringSubscription;
use App\Notifications\Admin\NewContactMessage;
use App\Notifications\Admin\NewOrder;
use App\Notifications\Admin\NewPaymentProof;
use App\Notifications\Admin\OnlinePaymentReceived;
use App\Notifications\ChatMessageReceived;
use App\Notifications\User\AccessRevoked;
use App\Notifications\User\ExpiryWarning;
use App\Notifications\User\OrderCreated;
use App\Notifications\User\PaymentApproved;
use App\Notifications\User\PaymentReceipt;
use App\Notifications\User\PaymentRejected;
use App\Notifications\User\PaymentSubmitted;
use App\Notifications\User\SoftwareDelivered;
use App\Notifications\User\SubscriptionActivated;
use App\Notifications\User\SubscriptionExpired;
use App\Notifications\User\ToolKeyDelivered;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The page a notification leads to. Clicking the notification opens it, and
 * opening it any other way counts as having seen the notification.
 */
final class NotificationTarget
{
    /** Notification class => [route name, data key holding the record id (null: a list page)]. */
    private const ADMIN = [
        ErrorOccurred::class => ['admin.error-logs.show', 'error_log_id'],
        NewOrder::class => ['admin.orders.show', 'order_id'],
        NewPaymentProof::class => ['admin.payments.show', 'payment_id'],
        OnlinePaymentReceived::class => ['admin.payments.show', 'payment_id'],
        NewContactMessage::class => ['admin.contact-messages.show', 'contact_message_id'],
        ExpiringSubscription::class => ['admin.subscriptions.show', 'subscription_id'],
        AccountUnavailable::class => ['admin.accounts.index', null],
        ChatMessageReceived::class => ['admin.chat.show', 'conversation_id'],
    ];

    private const CUSTOMER = [
        OrderCreated::class => ['user.orders.show', 'order_id'],
        SoftwareDelivered::class => ['user.orders.show', 'order_id'],
        ToolKeyDelivered::class => ['user.orders.show', 'order_id'],
        PaymentSubmitted::class => ['user.payments.show', 'payment_id'],
        PaymentApproved::class => ['user.payments.show', 'payment_id'],
        PaymentRejected::class => ['user.payments.show', 'payment_id'],
        PaymentReceipt::class => ['user.payments.show', 'payment_id'],
        SubscriptionActivated::class => ['user.subscriptions.show', 'subscription_id'],
        SubscriptionExpired::class => ['user.subscriptions.show', 'subscription_id'],
        ExpiryWarning::class => ['user.subscriptions.show', 'subscription_id'],
        AccessRevoked::class => ['user.subscriptions.show', 'subscription_id'],
        ChatMessageReceived::class => ['user.chat.show', 'conversation_id'],
    ];

    /** Null when there is no particular page for it. Never a URL on another host. */
    public static function url(DatabaseNotification $notification, User $user): ?string
    {
        // For a server error the stored url is the page that crashed; the admin wants the log entry.
        if ($notification->type !== ErrorOccurred::class) {
            $url = $notification->data['url'] ?? null;
            $home = url('/');
            if (is_string($url) && ($url === $home || str_starts_with($url, $home.'/'))) {
                return $url;
            }
        }

        $map = $user->is_admin ? self::ADMIN + self::CUSTOMER : self::CUSTOMER;
        if (! isset($map[$notification->type])) {
            return null;
        }

        [$route, $key] = $map[$notification->type];
        if ($key === null) {
            return route($route);
        }
        $id = $notification->data[$key] ?? null;

        return $id ? route($route, $id) : null;
    }
}
