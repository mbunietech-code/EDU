<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Snippe card payments (Visa / Mastercard), charged directly in TZS — no
 * exchange rate needed. The customer is sent to Snippe's hosted card page
 * (processed through Selcom) and comes straight back; there is no OAuth
 * token, the API key itself is the bearer token, and no callback URL needs
 * registering on Snippe's side (it is sent with every payment request).
 */
class SnippeCardGateway implements MobileMoneyGateway
{
    public function key(): string
    {
        return 'snippe_card';
    }

    public function label(): string
    {
        return $this->config('label', 'Card (Visa / Mastercard)');
    }

    public function usesRedirect(): bool
    {
        return true;
    }

    public function isEnabled(): bool
    {
        return (bool) $this->config('enabled') && filled($this->config('api_key'));
    }

    public function networks(): array
    {
        return [];
    }

    /**
     * Cards are charged in TZS as-is: no conversion.
     */
    public function currency(): string
    {
        return 'TZS';
    }

    public function chargeFor(float $tzs): ?float
    {
        return max(1.0, round($tzs));
    }

    public function testConnection(): void
    {
        try {
            $response = $this->client()->get($this->url('/v1/payments/balance'));
        } catch (ConnectionException $e) {
            throw new GatewayException('Could not reach Snippe. Please try again.', previous: $e);
        }

        if (! $response->successful() || $response->json('status') !== 'success') {
            Log::warning('Snippe test connection failed', ['status' => $response->status(), 'body' => $response->json() ?? $response->body()]);

            throw new GatewayException('Snippe rejected the API key.');
        }
    }

    /**
     * The API key is used directly as the bearer token; nothing is cached.
     */
    public function forgetToken(): void
    {
    }

    public function initiate(GatewayPayment $payment): ?string
    {
        $user = $payment->user;
        $name = trim((string) ($payment->checkoutDetails['name'] ?? $user?->name));
        [$first, $last] = array_pad(preg_split('/\s+/', $name, 2) ?: [], 2, '');
        $fromApp = (bool) ($payment->checkoutDetails['from_app'] ?? false);

        $returnUrl = $fromApp
            ? route('payments.gateway.return', $payment->external_id)
            : route('user.payments.mobile.show', [$payment->order_id, $payment->id]);
        $cancelUrl = $fromApp
            ? route('payments.gateway.cancel', $payment->external_id)
            : $returnUrl;

        try {
            $response = $this->client()
                ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
                ->post($this->url('/v1/payments'), [
                    'payment_type' => 'card',
                    'details' => [
                        'amount' => (int) round((float) $payment->amount),
                        'currency' => 'TZS',
                        'redirect_url' => $returnUrl,
                        'cancel_url' => $cancelUrl,
                    ],
                    'phone_number' => $payment->phone ?: null,
                    'customer' => [
                        'firstname' => Str::limit($first !== '' ? $first : 'Customer', 60, ''),
                        'lastname' => Str::limit($last !== '' ? $last : '-', 60, ''),
                        'email' => (string) $user?->email,
                        'address' => (string) $this->config('billing_address', 'N/A'),
                        'city' => (string) $this->config('billing_city', 'Dar es Salaam'),
                        'state' => (string) $this->config('billing_state', 'DSM'),
                        'postcode' => (string) $this->config('billing_postcode', '00000'),
                        'country' => 'TZ',
                    ],
                    'webhook_url' => $this->webhookUrl(),
                    'metadata' => ['order_id' => $payment->external_id],
                ]);
        } catch (ConnectionException $e) {
            throw new GatewayException('Could not reach Snippe. Please try again.', previous: $e);
        }

        $data = $response->json('data') ?? [];
        $link = $data['payment_url'] ?? null;
        $reference = $data['reference'] ?? null;

        if (! $response->successful() || blank($link) || blank($reference)) {
            Log::warning('Snippe card payment failed', ['status' => $response->status(), 'body' => $response->json() ?? $response->body()]);

            throw GatewayException::fromResponse($response, 'Card payment could not be started.');
        }

        $payment->update([
            'charged_amount' => $payment->amount,
            'charged_currency' => 'TZS',
            'payer_email' => $user?->email,
            'redirect_url' => $link,
        ]);

        return (string) $reference;
    }

    public function fetchStatus(GatewayPayment $payment): ?array
    {
        $pending = ['status' => 'pending', 'reference' => null, 'amount' => null];

        if (blank($payment->provider_transaction_id)) {
            return $pending;
        }

        try {
            $response = $this->client()->get($this->url('/v1/payments/'.$payment->provider_transaction_id));
        } catch (ConnectionException) {
            return $pending;
        }

        if ($response->status() === 404) {
            return $pending;
        }

        $data = $response->json('data') ?? [];

        if (! $response->successful() || ! is_array($data)) {
            return $pending;
        }

        return $this->mapStatus($data);
    }

    /**
     * Webhooks only trigger a re-check: the result always comes from
     * fetchStatus against Snippe itself, never trusted off the payload
     * alone (the callback URL is already protected by the secret token).
     */
    public function parseCallback(Request $request): array
    {
        $orderId = (string) ($request->input('data.metadata.order_id') ?? '');

        return [
            'external_id' => preg_match('/^[A-Za-z0-9]{8,30}$/', $orderId) ? $orderId : null,
            'status' => null,
            'reference' => null,
            'amount' => null,
            'verify' => true,
        ];
    }

    protected function mapStatus(array $data): array
    {
        $status = (string) ($data['status'] ?? 'pending');
        $amount = (float) ($data['amount']['value'] ?? 0);
        $reference = $data['external_reference'] ?? $data['reference'] ?? null;

        return match ($status) {
            'completed' => ['status' => 'success', 'reference' => $reference, 'amount' => $amount],
            'failed', 'voided' => ['status' => 'failed', 'reference' => $reference, 'amount' => null, 'message' => 'The payment was declined or cancelled.'],
            'expired' => ['status' => 'failed', 'reference' => $reference, 'amount' => null, 'message' => 'The payment expired.'],
            default => ['status' => 'pending', 'reference' => null, 'amount' => null],
        };
    }

    protected function webhookUrl(): string
    {
        return route('api.payments.callback', ['snippe_card', app(PaymentGatewaySettingsService::class)->callbackToken()]);
    }

    protected function client()
    {
        return Http::acceptJson()->asJson()->timeout(30)->withToken((string) $this->config('api_key'));
    }

    protected function url(string $path): string
    {
        return rtrim((string) $this->config('base_url', 'https://api.snippe.sh'), '/').$path;
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return config("payments.gateways.snippe_card.{$key}", $default);
    }
}
