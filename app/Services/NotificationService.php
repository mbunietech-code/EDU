<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Notifications\User\OrderCreated;
use App\Notifications\User\PaymentSubmitted;
use App\Notifications\User\PaymentApproved;
use App\Notifications\User\PaymentRejected;
use App\Notifications\User\SubscriptionActivated;
use App\Notifications\User\SoftwareDelivered;
use App\Notifications\User\ToolKeyDelivered;
use App\Notifications\User\ExpiryWarning;
use App\Notifications\User\SubscriptionExpired;
use App\Notifications\User\AccessRevoked;
use App\Notifications\Admin\NewOrder;
use App\Notifications\Admin\NewPaymentProof;
use App\Notifications\Admin\NewContactMessage;
use App\Notifications\Admin\ExpiringSubscription;
use App\Notifications\Admin\AccountUnavailable;
use App\Notifications\ChatMessageReceived;
use App\Notifications\Admin\ResearchSubmitted;
use App\Notifications\User\ResearchReviewed;
use App\Support\AdminNotifications;
use Illuminate\Support\Facades\Notification;

class NotificationService
{
    public function notifyOrderCreated(User $user, $order): void
    {
        Notification::send($user, new OrderCreated($order));
        $admins = AdminNotifications::recipientsFor(NewOrder::class);
        Notification::send($admins, new NewOrder($order));
    }

    public function notifyPaymentSubmitted(User $user, $payment): void
    {
        Notification::send($user, new PaymentSubmitted($payment));
    }

    public function notifyPaymentApproved(User $user, $payment): void
    {
        Notification::send($user, new PaymentApproved($payment));
    }

    /**
     * Receipt email for an online payment. Never throws: a mail problem must
     * not undo a payment that already went through.
     */
    public function notifyPaymentReceipt(\App\Models\Payment $payment, \App\Models\GatewayPayment $gatewayPayment): void
    {
        try {
            Notification::sendNow($payment->user, new \App\Notifications\User\PaymentReceipt($payment, $gatewayPayment));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Email every admin about an online payment so they process the order.
     */
    public function notifyAdminsOnlinePayment(\App\Models\Payment $payment, \App\Models\GatewayPayment $gatewayPayment): void
    {
        try {
            $admins = AdminNotifications::recipientsFor(\App\Notifications\Admin\OnlinePaymentReceived::class);
            Notification::sendNow($admins, new \App\Notifications\Admin\OnlinePaymentReceived($payment, $gatewayPayment));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function notifyPaymentRejected(User $user, $payment): void
    {
        Notification::send($user, new PaymentRejected($payment));
    }

    public function notifySubscriptionActivated(User $user, $subscription): void
    {
        Notification::send($user, new SubscriptionActivated($subscription));
    }

    public function notifySoftwareDelivered(User $user, $order): void
    {
        Notification::send($user, new SoftwareDelivered($order));
    }

    public function notifyToolKeyDelivered(User $user, $order): void
    {
        Notification::send($user, new ToolKeyDelivered($order));
    }

    public function notifyExpiryWarning(User $user, $subscription): void
    {
        Notification::send($user, new ExpiryWarning($subscription));
    }

    public function notifySubscriptionExpired(User $user, $subscription): void
    {
        Notification::send($user, new SubscriptionExpired($subscription));
    }

    public function notifyUserAccessRevoked(User $user, $subscription): void
    {
        Notification::send($user, new AccessRevoked($subscription));
    }

    public function notifyAdminNewOrder($order): void
    {
        $admins = AdminNotifications::recipientsFor(NewOrder::class);
        Notification::send($admins, new NewOrder($order));
    }

    public function notifyAdminNewPaymentProof($payment): void
    {
        $admins = AdminNotifications::recipientsFor(NewPaymentProof::class);
        Notification::send($admins, new NewPaymentProof($payment));
    }

    public function notifyAdminNewContactMessage($contactMessage): void
    {
        $admins = AdminNotifications::recipientsFor(NewContactMessage::class);
        Notification::send($admins, new NewContactMessage($contactMessage));
    }

    public function notifyAdminsResearchSubmitted(\App\Models\Research $research): void
    {
        $admins = AdminNotifications::recipientsFor(ResearchSubmitted::class);
        Notification::send($admins, new ResearchSubmitted($research));
    }

    public function notifyAuthorResearchReviewed(\App\Models\Research $research, string $action, ?string $comment = null): void
    {
        if ($research->author) {
            Notification::send($research->author, new ResearchReviewed($research, $action, $comment));
        }
    }

    public function notifyAdminExpiringSubscription($subscription): void
    {
        $admins = AdminNotifications::recipientsFor(ExpiringSubscription::class);
        Notification::send($admins, new ExpiringSubscription($subscription));
    }

    public function notifyAdminAccountUnavailable(Product $product): void
    {
        $admins = AdminNotifications::recipientsFor(AccountUnavailable::class);
        Notification::send($admins, new AccountUnavailable($product));
    }

    public function notifyUserNewChatMessage(\App\Models\Conversation $conversation): void
    {
        // A VPN-only customer reads the reply in the VPN app; there is no account to notify.
        if ($conversation->isExternalOnly()) {
            return;
        }

        Notification::send($conversation->user, new ChatMessageReceived($conversation, 'Admin'));
    }

    public function notifyAdminsNewChatMessage(\App\Models\Conversation $conversation): void
    {
        $admins = AdminNotifications::recipients('chat.view');
        Notification::send($admins, new ChatMessageReceived($conversation, $conversation->user->name));
    }
}
