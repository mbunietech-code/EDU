<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentThrottleTest extends TestCase
{
    use CreatesOrderContext;
    use RefreshDatabase;

    /** Without a prefix, every throttle:N,M route shares one counter per user. */
    public function test_each_payment_route_counts_only_its_own_requests(): void
    {
        $context = $this->createOrderContext();
        $this->actingAs($context['user']);

        for ($i = 0; $i < 6; $i++) {
            $this->assertNotSame(429, $this->post(route('user.payments.channel.store', $context['order']))->status());
        }

        // The limit still protects the route that was hammered...
        $this->post(route('user.payments.channel.store', $context['order']))->assertStatus(429);

        // ...but does not block the other ways to pay.
        $this->assertNotSame(429, $this->post(route('user.payments.paypal.start', $context['order']))->status());
        $this->assertNotSame(429, $this->post(route('user.payments.mobile.store', $context['order']))->status());
    }
}
