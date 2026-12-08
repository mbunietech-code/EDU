<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One way to pay at checkout (M-Pesa via ClickPesa, card via PesaPal, ...).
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
     * hosted – PesaPal's form inside our checkout page
     * card   – a card gateway's own secure page (ClickPesa: inside this
     *           page; Snippe: the customer is sent there and back)
     * billpay – ClickPesa control number the customer pays from their phone
     * paypal – PayPal
     * manual – QR code and proof upload
     */
    public function flow(): string
    {
        return match (true) {
            $this->kind === 'manual' => 'manual',
            $this->gateway === 'paypal' => 'paypal',
            in_array($this->gateway, ['clickpesa_card', 'snippe_card'], true) => 'card',
            $this->gateway === 'clickpesa_billpay' => 'billpay',
            $this->gateway === 'pesapal' => 'hosted',
            default => 'push',
        };
    }

    /**
     * Only our own forms ask for the number. PesaPal asks on its own form,
     * so asking here too would make the customer type it twice.
     */
    public function needsPhone(): bool
    {
        return in_array($this->flow(), ['push', 'card'], true);
    }

    /** Pay straight away: no fields to fill on our page. */
    public function isOneClick(): bool
    {
        return in_array($this->flow(), ['hosted', 'paypal', 'billpay'], true);
    }

    public function needsName(): bool
    {
        return $this->flow() === 'card';
    }
}
