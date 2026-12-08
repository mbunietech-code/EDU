<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use App\Services\CurrencyRateService;
use Illuminate\Support\Str;

/**
 * Abliner card payments (Visa, Mastercard) on Abliner's hosted page. Uses the
 * Abliner keys and webhook; cards are charged in USD (minimum USD 0.50), so the
 * TZS order total is converted at today's rate, as with ClickPesa cards.
 */
class AblinerCardGateway extends AblinerGateway
{
    private const MINIMUM_USD = 0.50;

    public function __construct(protected CurrencyRateService $rates)
    {
    }

    public function key(): string
    {
        return 'abliner_card';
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
        // Needs the Abliner keys, but not Abliner mobile money switched on.
        return (bool) $this->config('enabled') && $this->hasKeys();
    }

    public function currency(): string
    {
        return 'USD';
    }

    public function chargeFor(float $tzs): ?float
    {
        $converted = $this->rates->convert($tzs, $this->currency());

        return $converted ? max(self::MINIMUM_USD, round($converted, 2)) : null;
    }

    public function initiate(GatewayPayment $payment): ?string
    {
        $charge = $this->chargeFor((float) $payment->amount);

        if (! $charge) {
            throw new GatewayException('Card payments are temporarily unavailable. Please use another payment method.');
        }

        $response = $this->deposit($payment, array_filter([
            'amount' => $charge,
            'method' => 'card',
            'currency' => $this->currency(),
            'phone' => $payment->phone ?: null,
        ], fn ($value) => $value !== null));

        $link = (string) $response->json('data.payment_url');

        // The link comes from Abliner's own API over TLS; the card page itself
        // may be hosted by its card processor, so only https is required.
        if (! Str::startsWith($link, 'https://')) {
            throw new GatewayException('Card payment could not be started.');
        }

        $payment->update([
            'charged_amount' => $charge,
            'charged_currency' => $this->currency(),
            'payer_email' => $payment->user?->email,
            'redirect_url' => $link,
        ]);

        return $this->idFrom($response);
    }
}
