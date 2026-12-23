<?php

namespace Tests\Feature;

use App\Hub\Hub;
use App\Hub\HubSignature;
use App\Models\HubInboxEvent;
use App\Models\HubOutboxEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Same suite in EDU, MChat and VPN — only these constants differ. */
class HubTest extends TestCase
{
    use RefreshDatabase;

    private const SELF = 'edu';

    private const PEER = 'vpn';

    private const ENDPOINT = '/api/hub/events';

    private const SECRET = 'test-shared-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'hub.system' => self::SELF,
            'hub.peers' => [
                self::PEER => ['url' => 'https://peer.test/hub/events', 'secret' => self::SECRET],
                'unconfigured' => ['url' => null, 'secret' => null],
            ],
        ]);
    }

    /** @param array<string,mixed> $overrides */
    private function envelope(array $overrides = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'type' => 'hub.ping',
            'source' => self::PEER,
            'occurred_at' => now()->toIso8601String(),
            'data' => ['from' => self::PEER],
        ], $overrides);
    }

    /** @param array<string,mixed> $envelope */
    private function sendSigned(array $envelope, ?string $secret = self::SECRET, ?int $timestamp = null, string $source = self::PEER)
    {
        $body = json_encode($envelope);
        $timestamp ??= now()->timestamp;

        return $this->call('POST', self::ENDPOINT, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SOURCE' => $source,
            'HTTP_X_HUB_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_HUB_SIGNATURE' => HubSignature::sign((string) $secret, $timestamp, $body),
        ], $body);
    }

    public function test_signed_event_is_processed_once(): void
    {
        $envelope = $this->envelope();

        $this->sendSigned($envelope)->assertOk()->assertJson(['status' => 'processed']);
        $this->sendSigned($envelope)->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertSame(1, HubInboxEvent::count());
        $event = HubInboxEvent::first();
        $this->assertSame('processed', $event->status);
        $this->assertSame(['from' => self::PEER], $event->data());
    }

    public function test_unknown_event_type_is_stored_as_ignored(): void
    {
        $this->sendSigned($this->envelope(['type' => 'something.new']))
            ->assertOk()->assertJson(['status' => 'ignored']);

        $this->assertSame('ignored', HubInboxEvent::first()->status);
    }

    public function test_requests_that_are_not_properly_signed_are_refused(): void
    {
        $this->sendSigned($this->envelope(), secret: 'wrong')->assertStatus(401);
        $this->sendSigned($this->envelope(), timestamp: now()->subMinutes(10)->timestamp)->assertStatus(401);
        $this->sendSigned($this->envelope(['source' => 'unconfigured']), source: 'unconfigured')->assertStatus(401);
        $this->postJson(self::ENDPOINT, $this->envelope())->assertStatus(401);

        $this->assertSame(0, HubInboxEvent::count());
    }

    public function test_envelope_source_must_match_the_signer(): void
    {
        config(['hub.peers.other' => ['url' => 'https://other.test', 'secret' => 'other-secret']]);

        $this->sendSigned($this->envelope(['source' => 'other']))->assertStatus(422);
    }

    public function test_publish_queues_only_for_configured_peers_and_delivers_signed(): void
    {
        Http::fake(['peer.test/*' => Http::response(['status' => 'processed'])]);

        $id = app(Hub::class)->publish('hub.ping', ['n' => 1]);

        $this->assertSame([self::PEER], HubOutboxEvent::pluck('target')->all());

        $this->artisan('hub:deliver')->assertSuccessful();

        $this->assertNotNull(HubOutboxEvent::first()->delivered_at);
        Http::assertSent(function (HttpRequest $request) use ($id) {
            $payload = json_decode($request->body(), true);

            return $request->url() === 'https://peer.test/hub/events'
                && $request->header('X-Hub-Source')[0] === self::SELF
                && $payload['id'] === $id
                && $payload['source'] === self::SELF
                && HubSignature::verify(
                    self::SECRET,
                    (int) $request->header('X-Hub-Timestamp')[0],
                    $request->body(),
                    $request->header('X-Hub-Signature')[0],
                );
        });
    }

    public function test_failed_delivery_is_retried_later_then_given_up(): void
    {
        Http::fake(['peer.test/*' => Http::response('down', 503)]);
        config(['hub.max_attempts' => 2]);

        app(Hub::class)->publish('hub.ping');
        $this->artisan('hub:deliver')->assertSuccessful();

        $event = HubOutboxEvent::first();
        $this->assertNull($event->delivered_at);
        $this->assertSame(1, $event->attempts);
        $this->assertTrue($event->next_attempt_at->isFuture());
        $this->assertStringContainsString('503', $event->last_error);

        // Not due yet: nothing is sent.
        $this->artisan('hub:deliver');
        $this->assertSame(1, $event->fresh()->attempts);

        $this->travel(3)->minutes();
        $this->artisan('hub:deliver');
        $event->refresh();
        $this->assertSame(2, $event->attempts);
        $this->assertNull($event->next_attempt_at, 'gives up after max_attempts');
    }
}
