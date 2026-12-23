<?php

namespace Tests\Feature;

use App\Models\HubOutboxEvent;
use App\Services\PaymentApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MbunieAiSyncTest extends TestCase
{
    use RefreshDatabase, CreatesOrderContext;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hub.system' => 'edu',
            'hub.peers' => [
                'mbunie' => ['url' => 'https://mbunie.test/api/hub/events', 'secret' => 'mbunie-secret'],
            ],
        ]);
    }

    public function test_approved_mbunie_plan_queues_a_signed_event_and_shows_the_link(): void
    {
        $context = $this->createOrderContext();
        $context['plan']->update(['mbunie_plan_code' => 'plus', 'name' => 'Plus']);

        app(PaymentApprovalService::class)->approve($this->createPendingPayment($context['order'], $context['user']));

        $event = HubOutboxEvent::where('target', 'mbunie')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame('mbunie.plan.activated', $event->type);
        $payload = $event->payload['data'];
        $this->assertSame('plus', $payload['plan']);
        $this->assertSame('Plus', $payload['plan_name']);
        $this->assertSame($context['user']->email, $payload['email']);
        $this->assertSame($context['user']->id, $payload['hub_user_id']);
        $this->assertSame($context['order']->subscription->expiry_date->toDateString(), $payload['expires_at']);

        $this->actingAs($context['user'])->get(route('user.orders.show', $context['order']))
            ->assertOk()->assertSee('Open Mbunie AI');
    }

    public function test_product_without_mbunie_code_does_not_queue_an_event(): void
    {
        $context = $this->createOrderContext();

        app(PaymentApprovalService::class)->approve($this->createPendingPayment($context['order'], $context['user']));

        $this->assertSame(0, HubOutboxEvent::where('target', 'mbunie')->count());
    }
}
