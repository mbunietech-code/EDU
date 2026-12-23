<?php

namespace App\Services;

use App\Models\Refund;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Money back for the days a customer did not use: each day used costs what they
 * paid divided by 30 (a plan shorter than 30 days is divided by its own days),
 * and the rest is returned. The money itself is sent by the admin; this records it and ends the service.
 */
class RefundService
{
    /** A day used costs the price divided by this, however long the plan is. */
    public const DAYS_IN_PRICE = 30;

    /**
     * @return array{error:?string, paid:float, total_days:int, used_days:int, divisor:int, per_day:float, amount:float, from:?CarbonImmutable, requested:CarbonImmutable}
     */
    public function quote(Subscription $subscription, ?string $requestedOn = null): array
    {
        $tz = config('app.timezone');
        $requested = CarbonImmutable::parse($requestedOn ?: 'today', $tz)->startOfDay();
        $order = $subscription->order;
        $plan = $subscription->plan;
        $out = ['error' => null, 'paid' => (float) ($order?->amount ?? 0), 'total_days' => (int) ($plan?->duration_days ?? 0), 'used_days' => 0, 'divisor' => self::DAYS_IN_PRICE, 'per_day' => 0.0, 'amount' => 0.0, 'from' => null, 'requested' => $requested];

        if (! $order || $order->status !== 'confirmed' || $out['paid'] <= 0) {
            return ['error' => 'There is no confirmed payment on this subscription to give back.'] + $out;
        }
        if (! $plan || $plan->isLifetime() || $out['total_days'] < 1) {
            return ['error' => 'A lifetime plan has no days to count, so it cannot be refunded this way.'] + $out;
        }
        if (Refund::where('order_id', $order->id)->exists()) {
            return ['error' => 'This order has already been refunded.'] + $out;
        }
        if ($subscription->status === 'revoked') {
            return ['error' => 'Access to this subscription was already revoked.'] + $out;
        }

        // A renewal's days start where the old ones ended, not on the day they first joined.
        $from = CarbonImmutable::parse($subscription->start_date->toDateString(), $tz);
        if ($order->isRenewal()) {
            $from = CarbonImmutable::parse($subscription->expiry_date->toDateString(), $tz)->subDays($out['total_days']);
            if ($from->lt(CarbonImmutable::parse($subscription->start_date->toDateString(), $tz))) {
                $from = CarbonImmutable::parse($subscription->start_date->toDateString(), $tz);
            }
        }
        $used = $from->gte($requested) ? 0 : (int) round($from->diffInDays($requested, true));
        $used = min($used, $out['total_days']);
        $divisor = min(self::DAYS_IN_PRICE, $out['total_days']);
        $amount = (float) max(0, floor($out['paid'] * ($divisor - $used) / $divisor));

        return array_merge($out, [
            'from' => $from, 'used_days' => $used, 'divisor' => $divisor, 'per_day' => $out['paid'] / $divisor, 'amount' => $amount,
            'error' => $amount > 0 ? null : 'The days used cost as much as was paid, so there is nothing to give back.',
        ]);
    }

    /** @param array{requested_on:string, method:string, reference:string, reason:string} $data */
    public function refund(Subscription $subscription, array $data, User $by): Refund
    {
        $refund = DB::transaction(function () use ($subscription, $data, $by) {
            $locked = Subscription::whereKey($subscription->id)->lockForUpdate()->with(['order', 'plan', 'account', 'user'])->firstOrFail();
            $quote = $this->quote($locked, $data['requested_on']);
            if ($quote['error']) {
                throw ValidationException::withMessages(['refund' => $quote['error']]);
            }

            $refund = Refund::create([
                'order_id' => $locked->order_id, 'subscription_id' => $locked->id, 'user_id' => $locked->user_id,
                'amount_paid' => $quote['paid'], 'total_days' => $quote['total_days'], 'used_days' => $quote['used_days'], 'amount' => $quote['amount'],
                'requested_on' => $quote['requested']->toDateString(), 'method' => $data['method'], 'reference' => $data['reference'], 'reason' => $data['reason'],
                'refunded_by' => $by->id,
            ]);

            if ($quote['from']->gt($quote['requested']) && $locked->order->isRenewal()) {
                // Only the renewal that has not started is given back: the days paid for earlier stay.
                $locked->update(['expiry_date' => $quote['from']]);
            } else {
                $locked->update(['status' => 'revoked']);
                if ($locked->account && $locked->account->status === 'assigned') {
                    $locked->account->release();
                }
            }

            return $refund;
        });

        \App\Models\ActivityLog::log('subscription_refunded', 'Subscription', $subscription->id, [
            'refund_id' => $refund->id, 'amount' => (float) $refund->amount, 'used_days' => $refund->used_days, 'reference' => $refund->reference,
        ]);
        try {
            $fresh = Subscription::with(['plan', 'user', 'order'])->find($subscription->id);
            if ($fresh) {
                $sync = app(MbunieAiSync::class);
                $fresh->status === 'revoked'
                    ? $sync->publishRevoked($fresh)
                    : $sync->publishForSubscription($fresh, 'mbunie.plan.renewed');
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $this->tellCustomer($refund);

        return $refund;
    }

    private function tellCustomer(Refund $refund): void
    {
        $user = $refund->user;
        if (! $user?->email) {
            return;
        }
        $text = "Hello {$user->name},\n\nWe have refunded TZS ".number_format((float) $refund->amount)." to you by {$refund->method} (reference {$refund->reference}).\n"
            ."You paid TZS ".number_format((float) $refund->amount_paid)." and used {$refund->used_days} days.\n\n".config('app.name');
        try {
            Mail::raw($text, fn ($mail) => $mail->to($user->email)->subject('Your refund from '.config('app.name')));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
