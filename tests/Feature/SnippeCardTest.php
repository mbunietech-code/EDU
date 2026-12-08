<?php

namespace Tests\Feature;

use App\Models\GatewayPayment;
use App\Models\Payment;
use App\Services\Payments\GatewayPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SnippeCardTest extends TestCase
{
    use CreatesOrderContext;
    use RefreshDatabase;

    private const TOKEN = 'snippe-callback-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.callback_token' => self::TOKEN,
            'payments.gateways.snippe_card.enabled' => true,
            'payments.gateways.snippe_card.api_key' => 'snippe-key',
        ]);
    }

    private function fakeSnippe(string $status = 'pending'): void
    {
        Http::fake([
            'api.snippe.sh/v1/payments' => Http::response([
                'status' => 'success',
                'code' => 201,
                'data' => [
                    'amount' => ['value' => 45000, 'currency' => 'TZS'],
                    'object' => 'payment',
                    'payment_type' => 'card',
                    'payment_url' => 'https://tz.selcom.online/paymentgw/checkout/abc123/',
                    'reference' => 'snp-ref-123',
                    'status' => 'pending',
                ],
            ], 201),
            'api.snippe.sh/v1/payments/snp-ref-123' => Http::response([
                'status' => 'success',
                'code' => 200,
                'data' => [
                    'amount' => ['value' => 45000, 'currency' => 'TZS'],
                    'external_reference' => 'S20388368013',
                    'reference' => 'snp-ref-123',
                    'status' => $status,
                ],
            ]),
        ]);
    }

    private function payByCard(array $context)
    {
        return $this->actingAs($context['user'])->post(route('user.payments.channel.store', $context['order']), [
            'channel' => 'snippe_card',
            'name' => 'Asha Juma',
            'phone' => '0712 345 678',
        ]);
    }

    public function test_card_payment_sends_the_customer_to_snippes_hosted_page_in_tzs(): void
    {
        $this->fakeSnippe();
        $context = $this->createOrderContext();

        $this->payByCard($context)->assertRedirect('https://tz.selcom.online/paymentgw/checkout/abc123/');
        $gatewayPayment = GatewayPayment::firstOrFail();

        $this->assertSame('snippe_card', $gatewayPayment->gateway);
        $this->assertSame('45000.00', $gatewayPayment->charged_amount);
        $this->assertSame('TZS', $gatewayPayment->charged_currency);
        $this->assertSame('snp-ref-123', $gatewayPayment->provider_transaction_id);

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'api.snippe.sh/v1/payments')
            && ! str_contains($request->url(), 'snp-ref-123')
            && $request['payment_type'] === 'card'
            && $request['details']['amount'] === 45000
            && $request['details']['currency'] === 'TZS'
            && $request['metadata']['order_id'] === $gatewayPayment->external_id
            && $request->hasHeader('Authorization', 'Bearer snippe-key'));
    }

    public function test_status_check_confirms_a_card_payment(): void
    {
        $this->fakeSnippe('completed');
        $context = $this->createOrderContext();
        $this->payByCard($context);

        $gatewayPayment = GatewayPayment::firstOrFail();
        app(GatewayPaymentService::class)->refresh($gatewayPayment, force: true);

        $payment = Payment::firstOrFail();
        $this->assertSame('approved', $payment->status);
        $this->assertSame('snippe_card', $payment->payment_method);
        $this->assertSame('45000.00', $payment->amount);
        $this->assertSame('confirmed', $context['order']->fresh()->status);
    }

    public function test_webhook_triggers_a_re_check_instead_of_trusting_the_payload(): void
    {
        $this->fakeSnippe('completed');
        $context = $this->createOrderContext();
        $this->payByCard($context);

        $gatewayPayment = GatewayPayment::firstOrFail();

        $this->postJson(route('api.payments.callback', ['snippe_card', self::TOKEN]), [
            'id' => 'evt_1',
            'type' => 'payment.completed',
            'data' => [
                'reference' => 'snp-ref-123',
                'status' => 'completed',
                'metadata' => ['order_id' => $gatewayPayment->external_id],
            ],
        ])->assertOk();

        $this->assertSame('approved', Payment::firstOrFail()->status);
    }

    public function test_card_needs_an_api_key_and_its_own_switch(): void
    {
        $card = app(GatewayPaymentService::class)->gateway('snippe_card');
        $this->assertTrue($card->isEnabled());

        config(['payments.gateways.snippe_card.enabled' => false]);
        $this->assertFalse($card->isEnabled());

        config(['payments.gateways.snippe_card.enabled' => true, 'payments.gateways.snippe_card.api_key' => null]);
        $this->assertFalse($card->isEnabled());
    }

    public function test_card_is_offered_on_the_payment_page_in_tzs(): void
    {
        $context = $this->createOrderContext();

        $this->actingAs($context['user'])->get(route('user.payments.create', $context['order']))
            ->assertOk()
            ->assertSee('Pay by card (Visa / Mastercard)')
            ->assertSee('TZS 45,000');
    }

    public function test_invalid_phone_is_rejected_before_calling_snippe(): void
    {
        $this->fakeSnippe();
        $context = $this->createOrderContext();

        $this->actingAs($context['user'])->post(route('user.payments.channel.store', $context['order']), [
            'channel' => 'snippe_card',
            'name' => 'Asha Juma',
            'phone' => '123',
        ])->assertSessionHasErrors('phone');

        Http::assertNothingSent();
    }
}
