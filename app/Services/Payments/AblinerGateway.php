<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Abliner mobile money (USSD push) in TZS. The result is never taken from the
 * webhook alone: a webhook only says "look again", and the answer comes from
 * Abliner's transactions endpoint.
 *
 * Every payment request is signed (HMAC-SHA256 of "{timestamp}.{body}" with the
 * webhook secret) and carries an Idempotency-Key, as Abliner requires for keys
 * created after 5 Oct 2026. Abliner has no sandbox.
 */
class AblinerGateway implements MobileMoneyGateway
{
    private const SUCCESS = ['completed'];

    private const FAILED = ['failed', 'cancelled', 'canceled', 'expired', 'rejected', 'reversed'];

    public function key(): string
    {
        return 'abliner';
    }

    public function label(): string
    {
        return $this->config('label', 'Abliner');
    }

    public function usesRedirect(): bool
    {
        return false;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->config('enabled') && $this->hasKeys();
    }

    public function networks(): array
    {
        return [];
    }

    protected function hasKeys(): bool
    {
        return filled(config('payments.gateways.abliner.api_key')) && filled(config('payments.gateways.abliner.webhook_secret'));
    }

    public function testConnection(): void
    {
        try {
            $response = Http::acceptJson()->timeout(30)
                ->withToken((string) $this->shared('api_key'))
                ->get($this->url('/balance'));
        } catch (ConnectionException $e) {
            throw new GatewayException('Could not reach Abliner. Please try again.', previous: $e);
        }

        if (! $response->successful()) {
            Log::warning('Abliner test connection failed', ['status' => $response->status(), 'body' => $response->json() ?? $response->body()]);

            throw GatewayException::fromResponse($response, 'Abliner rejected the API key.');
        }
    }

    /**
     * The API key is the bearer token itself; nothing is cached.
     */
    public function forgetToken(): void
    {
    }

    public function initiate(GatewayPayment $payment): ?string
    {
        $response = $this->deposit($payment, [
            'amount' => (int) round((float) $payment->amount),
            'method' => 'mobile',
            'currency' => 'TZS',
            'phone' => $payment->phone,
        ]);

        return $this->idFrom($response);
    }

    public function fetchStatus(GatewayPayment $payment): ?array
    {
        $pending = ['status' => 'pending', 'reference' => null, 'amount' => null];

        if (blank($payment->provider_transaction_id)) {
            return $pending;
        }

        try {
            $response = Http::acceptJson()->timeout(30)
                ->withToken((string) $this->shared('api_key'))
                ->get($this->url('/transactions'), ['id' => $payment->provider_transaction_id]);
        } catch (ConnectionException) {
            return $pending;
        }

        if (! $response->successful()) {
            return $pending;
        }

        $rows = $response->json('data');
        $rows = is_array($rows) ? (array_is_list($rows) ? $rows : [$rows]) : [];
        $row = collect($rows)->first(fn ($r) => is_array($r) && (string) ($r['id'] ?? '') === (string) $payment->provider_transaction_id);

        if (! $row) {
            return $pending;
        }

        $status = strtolower((string) ($row['status'] ?? ''));
        $reference = filled($row['provider_reference'] ?? null) ? (string) $row['provider_reference'] : null;

        if (in_array($status, self::SUCCESS, true)) {
            // The amount was fixed by us when the request was made.
            return ['status' => 'success', 'reference' => $reference, 'amount' => null];
        }

        if (in_array($status, self::FAILED, true)) {
            return ['status' => 'failed', 'reference' => $reference, 'amount' => null, 'message' => 'The payment was declined or cancelled.'];
        }

        return $pending;
    }

    /**
     * A webhook only triggers a re-check (verify = true). Its signature is
     * still checked, so forged ones are ignored before they cost an API call.
     */
    public function parseCallback(Request $request): array
    {
        $none = ['external_id' => null, 'status' => null, 'reference' => null, 'amount' => null, 'verify' => true];

        if (! $this->validSignature($request)) {
            Log::warning('Abliner webhook with a bad or missing signature ignored');

            return $none;
        }

        foreach (['data.reference', 'data.customer_reference'] as $path) {
            $value = (string) ($request->input($path) ?? '');

            if (preg_match('/^[A-Za-z0-9]{8,30}$/', $value)) {
                return ['external_id' => $value] + $none;
            }
        }

        return $none;
    }

    /**
     * HMAC-SHA256 (hex) of "{x-webhook-timestamp}.{raw body}" with the webhook
     * secret; timestamps older than 5 minutes are refused.
     */
    protected function validSignature(Request $request): bool
    {
        $secret = (string) $this->shared('webhook_secret');
        $timestamp = (string) $request->header('x-webhook-timestamp', '');
        $signature = (string) $request->header('x-webhook-signature', '');

        if ($secret === '' || $timestamp === '' || $signature === '' || ! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret), strtolower($signature));
    }

    /**
     * Send a signed collection request. $fields: amount, method, currency, phone.
     *
     * @throws GatewayException
     */
    protected function deposit(GatewayPayment $payment, array $fields): Response
    {
        $body = json_encode($fields + [
            'reference' => $payment->external_id,
            'callback_url' => route('api.payments.callback', ['abliner', app(PaymentGatewaySettingsService::class)->callbackToken()]),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $timestamp = (string) time();

        try {
            $response = Http::acceptJson()->timeout(30)
                ->withToken((string) $this->shared('api_key'))
                ->withHeaders([
                    'Idempotency-Key' => 'mh-'.$payment->external_id,
                    'x-abliner-timestamp' => $timestamp,
                    'x-abliner-signature' => hash_hmac('sha256', $timestamp.'.'.$body, (string) $this->shared('webhook_secret')),
                ])
                ->withBody($body, 'application/json')
                ->post($this->url('/deposits'));
        } catch (ConnectionException $e) {
            throw new GatewayException('Could not reach Abliner. Please try again.', previous: $e);
        }

        if (! $response->successful() || blank($response->json('data.id'))) {
            Log::warning('Abliner payment failed', ['status' => $response->status(), 'body' => $response->json() ?? $response->body()]);

            throw GatewayException::fromResponse($response, 'Abliner could not start the payment.');
        }

        return $response;
    }

    protected function idFrom(Response $response): string
    {
        return (string) $response->json('data.id');
    }

    protected function url(string $path): string
    {
        return rtrim((string) $this->shared('base_url', 'https://abliner.net/api/v1'), '/').$path;
    }

    /**
     * Keys are shared by the mobile and card gateways: always read from 'abliner'.
     */
    protected function shared(string $key, mixed $default = null): mixed
    {
        return config("payments.gateways.abliner.{$key}", $default);
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return config("payments.gateways.{$this->key()}.{$key}", $default);
    }
}
