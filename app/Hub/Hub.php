<?php

namespace App\Hub;

use App\Models\HubOutboxEvent;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Publishes events to the other Mbunie systems through an outbox, so a peer
 * being down never breaks the request that raised the event. `hub:deliver`
 * (every minute) sends what is due and retries with backoff.
 */
class Hub
{
    /**
     * Queue an event for every configured peer (or only those in $to).
     *
     * @param  array<string,mixed>  $data
     * @param  list<string>|null  $to
     * @return string the event id (shared by all targets)
     */
    public function publish(string $type, array $data = [], ?array $to = null): string
    {
        $envelope = [
            'id' => (string) Str::uuid(),
            'type' => $type,
            'source' => config('hub.system'),
            'occurred_at' => now()->toIso8601String(),
            'data' => $data,
        ];

        foreach ($this->targets($to) as $target) {
            HubOutboxEvent::create([
                'event_id' => $envelope['id'],
                'target' => $target,
                'type' => $type,
                'payload' => $envelope,
                'next_attempt_at' => now(),
            ]);
        }

        return $envelope['id'];
    }

    /**
     * Peers that have both a url and a secret.
     *
     * @param  list<string>|null  $only
     * @return list<string>
     */
    public function targets(?array $only = null): array
    {
        return collect(config('hub.peers', []))
            ->filter(fn ($peer) => filled($peer['url'] ?? null) && filled($peer['secret'] ?? null))
            ->keys()
            ->when($only !== null, fn ($keys) => $keys->intersect($only))
            ->values()
            ->all();
    }

    /**
     * Signed request/response call to a peer (e.g. the SSO code exchange),
     * as opposed to fire-and-forget events.
     *
     * @param  array<string,mixed>  $payload
     */
    public function post(string $peer, string $url, array $payload): Response
    {
        return $this->signedPost($peer, $url, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function signedPost(string $peer, string $url, string $body): Response
    {
        $secret = config("hub.peers.{$peer}.secret");
        if (blank($secret) || blank($url)) {
            throw new \RuntimeException("peer {$peer} is not configured");
        }

        $timestamp = now()->timestamp;

        return Http::timeout(10)
            ->withHeaders([
                'X-Hub-Source' => config('hub.system'),
                'X-Hub-Timestamp' => (string) $timestamp,
                'X-Hub-Signature' => HubSignature::sign($secret, $timestamp, $body),
                'Accept' => 'application/json',
            ])
            ->withBody($body, 'application/json')
            ->post($url);
    }

    public function deliver(HubOutboxEvent $event): bool
    {
        $body = json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        try {
            $response = $this->signedPost($event->target, (string) config("hub.peers.{$event->target}.url"), $body);

            if ($response->successful()) {
                $event->update([
                    'attempts' => $event->attempts + 1,
                    'delivered_at' => now(),
                    'next_attempt_at' => null,
                    'last_error' => null,
                ]);

                return true;
            }

            $error = "HTTP {$response->status()}: ".Str::limit($response->body(), 500);
        } catch (Throwable $e) {
            $error = Str::limit($e->getMessage(), 500);
        }

        $attempts = $event->attempts + 1;
        $event->update([
            'attempts' => $attempts,
            'last_error' => $error,
            // 2, 4, 8 … minutes, capped at an hour; give up after max_attempts.
            'next_attempt_at' => $attempts >= config('hub.max_attempts', 12)
                ? null
                : now()->addMinutes(min(2 ** $attempts, 60)),
        ]);

        return false;
    }

    /** @return array{delivered:int, failed:int} */
    public function deliverDue(int $limit = 50): array
    {
        $result = ['delivered' => 0, 'failed' => 0];

        HubOutboxEvent::query()
            ->whereNull('delivered_at')
            ->whereNotNull('next_attempt_at')
            ->where('next_attempt_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (HubOutboxEvent $event) use (&$result) {
                $this->deliver($event) ? $result['delivered']++ : $result['failed']++;
            });

        return $result;
    }
}
