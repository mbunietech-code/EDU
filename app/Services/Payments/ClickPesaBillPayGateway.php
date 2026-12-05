<?php

namespace App\Services\Payments;

use App\Models\GatewayPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;

/**
 * ClickPesa BillPay: each order gets its own control number, which the
 * customer pays from their phone menu or bank. Uses the ClickPesa keys,
 * token and webhook; each network is a checkout channel of its own.
 */
class ClickPesaBillPayGateway extends ClickPesaGateway
{
    /**
     * Menu steps per network, as ClickPesa documents them. ":number" is the
     * customer's control number, ":amount" the order amount.
     */
    public const STEPS = [
        'Mixx by Yas' => [
            'Dial *150*01#',
            'Choose 4 (Lipia Bili), then 3 (Ingiza Namba ya Kampuni)',
            'Company number: 889999',
            'Reference (Kumbukumbu ya Malipo): :number',
            'Amount: :amount, then your PIN',
        ],
        'Airtel Money' => [
            'Dial *150*60#',
            'Choose 5 (Lipia Bili), then 4 (Weka Namba ya Biashara)',
            'Business number: 901030',
            'Reference: :number',
            'Amount: :amount, press 1 to confirm, then your PIN',
        ],
        'HaloPesa' => [
            'Dial *150*88#',
            'Choose 4 (Lipia Bili), then 3 (Ingiza Namba ya Kampuni)',
            'Company number: 889999',
            'Reference (Kumbukumbu ya Malipo): :number',
            'Amount: :amount, then your PIN, then 1 to confirm',
        ],
        'CRDB' => [
            'SimBanking: dial *150*03#, choose 1 and enter your PIN',
            'Choose 4 (Pay Bills), 6 (Taasisi), 7 (Nyinginezo), then N and N',
            'Choose CLICKPESA',
            'Payment number: :number',
            'Amount: :amount, then confirm. At a branch or wakala, ask to pay a CLICKPESA bill with this number',
        ],
    ];

    public function key(): string
    {
        return 'clickpesa_billpay';
    }

    public function label(): string
    {
        return config('payments.gateways.clickpesa_billpay.label', 'ClickPesa Bill-Pay');
    }

    /**
     * @return list<string>
     */
    public static function steps(?string $network, string $number, float $amount): array
    {
        return array_map(
            fn (string $step) => strtr($step, [':number' => $number, ':amount' => number_format($amount)]),
            self::STEPS[$network] ?? []
        );
    }

    /** Only the mobile money preview exists; it proves the keys for bills too. */
    public function testConnection(): void
    {
        $this->token();
    }

    /**
     * Returns the control number. "EXACT" means only the full amount is taken.
     */
    public function initiate(GatewayPayment $payment): ?string
    {
        try {
            $response = $this->send('post', '/billpay/create-order-control-number', $this->withChecksum([
                'billDescription' => 'MbunieHub order '.($payment->order?->order_number ?? $payment->external_id),
                'billAmount' => (int) round((float) $payment->amount),
                'billPaymentMode' => 'EXACT',
            ]));
        } catch (ConnectionException $e) {
            throw new GatewayException('Could not reach ClickPesa. Please try again.', previous: $e);
        }

        $number = (string) $response->json('billPayNumber');

        if (! $response->successful() || $number === '') {
            Log::warning('ClickPesa control number failed', ['status' => $response->status(), 'body' => $response->json() ?? $response->body()]);

            throw GatewayException::fromResponse($response, 'Could not get a control number.');
        }

        return $number;
    }

    public function fetchStatus(GatewayPayment $payment): ?array
    {
        $result = $this->lookup((string) $payment->provider_transaction_id);

        // A refused attempt does not close the number: the customer may retry.
        if ($result['status'] === 'failed') {
            $result['status'] = 'pending';
        }

        return $result;
    }
}
