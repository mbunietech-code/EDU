<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One way to pay at checkout (M-Pesa via ClickPesa, card via Snippe, ...).
 * kind: mobile | card | bank | wallet | manual.
 */
class PaymentChannel extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'kind',
        'gateway',
        'network',
        'enabled',
        'sort_order',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * How checkout collects the payment:
     * push   – USSD prompt on the customer's phone (ClickPesa, AzamPay)
     * card   – a card gateway's own secure page (ClickPesa: inside this
     *           page; Snippe: the customer is sent there and back; Abliner:
     *           opened in a new tab while this page waits)
     * billpay – ClickPesa control number the customer pays from their phone
     * paypal – PayPal
     * manual – QR code and proof upload
     */
    public function flow(): string
    {
        return match (true) {
            $this->kind === 'manual' => 'manual',
            $this->gateway === 'paypal' => 'paypal',
            in_array($this->gateway, ['clickpesa_card', 'snippe_card', 'abliner_card'], true) => 'card',
            $this->gateway === 'clickpesa_billpay' => 'billpay',
            default => 'push',
        };
    }

    /**
     * Only push and card forms ask for the number on our page.
     */
    public function needsPhone(): bool
    {
        return in_array($this->flow(), ['push', 'card'], true);
    }

    /** Pay straight away: no fields to fill on our page. */
    public function isOneClick(): bool
    {
        return in_array($this->flow(), ['paypal', 'billpay'], true);
    }

    public function needsName(): bool
    {
        return $this->flow() === 'card';
    }
}
