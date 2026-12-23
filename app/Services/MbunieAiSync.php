<?php

namespace App\Services;

use App\Hub\Hub;
use App\Models\Order;
use App\Models\Subscription;

/**
 * Keeps a paid Mbunie AI plan on MbunieEduHub in step with mbunie.tech.
 * Events go through the Hub outbox (retried by hub:deliver); the SSO exchange
 * also returns the live entitlement as a fallback if an event is delayed.
 */
class MbunieAiSync
{
    public function publishForOrder(Order $order): ?string
    {
        $order->loadMissing(['plan', 'subscription', 'user']);
        $subscription = $order->subscription;
        if (! $subscription) {
            return null;
        }

        return $this->publishForSubscription(
            $subscription,
            $order->isRenewal() ? 'mbunie.plan.renewed' : 'mbunie.plan.activated'
        );
    }

    public function publishForSubscription(Subscription $subscription, ?string $type = null): ?string
    {
        $subscription->loadMissing(['plan', 'user', 'order']);
        $plan = $subscription->plan;
        $user = $subscription->user;
        if (! $plan || ! $user || ! $plan->mbunie_plan_code || ! $subscription->expiry_date) {
            return null;
        }
        if ($subscription->status === 'revoked') {
            return $this->publishRevoked($subscription);
        }

        $order = $subscription->order;
        $event = $type ?: ($order?->isRenewal() ? 'mbunie.plan.renewed' : 'mbunie.plan.activated');

        return app(Hub::class)->publish($event, [
            'email' => $user->email,
            'hub_user_id' => $user->id,
            'plan' => $plan->mbunie_plan_code,
            'plan_name' => $plan->name,
            'starts_at' => $subscription->start_date?->toDateString(),
            'expires_at' => $subscription->expiry_date->toDateString(),
            'subscription_id' => (string) $subscription->id,
            'order_id' => $order?->order_number,
        ], ['mbunie']);
    }

    public function publishRevoked(Subscription $subscription): ?string
    {
        $subscription->loadMissing(['plan', 'user']);
        $plan = $subscription->plan;
        $user = $subscription->user;
        if (! $plan || ! $user || ! $plan->mbunie_plan_code) {
            return null;
        }

        return app(Hub::class)->publish('mbunie.plan.revoked', [
            'email' => $user->email,
            'hub_user_id' => $user->id,
            'plan' => $plan->mbunie_plan_code,
            'subscription_id' => (string) $subscription->id,
        ], ['mbunie']);
    }

    /** Link the customer clicks after paying: starts Login with MbunieHub on mbunie.tech. */
    public static function launchUrl(): string
    {
        return rtrim((string) config('hub.mbunie_app_url', 'https://mbunie.tech'), '/').'/api/auth/hub/start';
    }
}
