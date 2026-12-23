<?php

namespace App\Services;

use App\Actions\Payments\RejectPayment;
use App\Actions\Payments\ApprovePayment;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;

class PaymentApprovalService
{
    protected ApprovePayment $approvePayment;
    protected RejectPayment $rejectPayment;
    protected SubscriptionService $subscriptionService;
    protected SoftwareAccessService $softwareAccessService;

    public function __construct(
        ApprovePayment $approvePayment,
        RejectPayment $rejectPayment,
        SubscriptionService $subscriptionService,
        SoftwareAccessService $softwareAccessService
    ) {
        $this->approvePayment = $approvePayment;
        $this->rejectPayment = $rejectPayment;
        $this->subscriptionService = $subscriptionService;
        $this->softwareAccessService = $softwareAccessService;
    }

    public function approve(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $this->approvePayment->execute($payment);

            $order = $payment->order;
            $order->update(['status' => 'confirmed', 'confirmed_at' => now()]);

            if ($order->isToolOrder()) {
                // Tool orders deliver a static product key already stored on the tool;
                // nothing further to activate, it becomes visible now that the order is confirmed.
            } elseif ($order->product->isSoftware()) {
                $this->softwareAccessService->activateForOrder($order);
            } elseif ($order->product->isVpn()) {
                // Remote call: only after the approval is committed, so a VPN
                // outage never rolls back a verified payment. Failures are kept
                // on the order and retried by mvpn:retry-activations.
                DB::afterCommit(fn () => app(VpnAccessService::class)->activateForOrder($order->fresh()));
            } elseif ($order->isRenewal()) {
                $this->subscriptionService->renewFromOrder($order);
            } else {
                $this->subscriptionService->createFromOrder($order);
            }

            \App\Models\ActivityLog::log(
                'payment_approved',
                'Payment',
                $payment->id,
                [
                    'order_id' => $order->id,
                    'subscription_id' => $order->subscription?->id,
                ]
            );

            // After the payment is safely committed, queue the Mbunie AI plan event.
            // Never let an integration problem undo or block an approved payment.
            $orderId = $order->id;
            DB::afterCommit(function () use ($orderId) {
                try {
                    $fresh = \App\Models\Order::with(['plan', 'subscription', 'user'])->find($orderId);
                    if ($fresh) {
                        app(MbunieAiSync::class)->publishForOrder($fresh);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        });
    }

    public function reject(Payment $payment, ?string $reason = null): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $this->rejectPayment->execute($payment, $reason);

            \App\Models\ActivityLog::log(
                'payment_rejected',
                'Payment',
                $payment->id,
                ['order_id' => $payment->order_id, 'reason' => $reason]
            );
        });
    }
}
