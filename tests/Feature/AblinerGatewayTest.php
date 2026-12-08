<?php

namespace Tests\Feature;

use App\Models\GatewayPayment;
use App\Models\Payment;
use App\Services\Payments\GatewayPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AblinerGatewayTest extends TestCase
{
    use CreatesOrderContext;
    use RefreshDatabase;

    private const TOKEN = 'abliner-callback-secret';

    private const SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'payments.callback_token' => self::TOKEN,
            'payments.gateways.abliner.enabled' => true,
            'payments.gateways.abliner.api_key' => 'tsl_live_key',
            'payments.gateways.abliner.webhook_secret' => self::SECRET,
            'payments.gateways.abliner_card.enabled' => true,
        ]);

        // 1 TZS = 0.0004 USD: the TZS 45,000 test order costs USD 18.00.
        Cache::put('currency_rates', ['USD' => 0.0004, 'CNY' => 0.0026], now()->addHour());
    }

    private function fakeAbliner(string $status = 'pending', ?string $paymentUrl = null): void
    {
        Http::fake([
            'abliner.net/api/v1/deposits' => Http::response([
                'data' => ['id' => 'dep-1', 'status' => 'pending', 'payment_url' => $paymentUrl],
            ], 201),
            'abliner.net/api/v1/transactions*' => Http::response([
                'data' => [['id' => 'dep-1', 'status' => $status, 'provider_reference' => 'PR-77']],
            ]),
            'abliner.net/api/v1/balance' => Http::response(['data' => ['TZS' => 0]]),
        ]);
    }

    private function pay(array $context, string $channel = 'abliner_mobile')
    {
        return $this->actingAs($context['user'])->post(route('user.payments.channel.store', $context['order']), [
            'channel' => $channel,
            'name' => 'Asha Juma',
            'phone' => '0712 345 678',
        ]);
    }

    private function webhook(GatewayPayment $payment, ?string $signature = null, ?int $timestamp = null)
    {
        $body = json_encode(['id' => 'evt_1', 'event' => 'transaction.completed', 'data' => ['id' => 'dep-1', 'reference' => $payment->external_id, 'status' => 'completed']]);
        $timestamp ??= time();
        $signature ??= hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET);

        return $this->call('POST', route('api.payments.callback', ['abliner', self::TOKEN]), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_mobile_push_is_signed_and_waits_for_the_customer(): void
    {
        $this->fakeAbliner();
        $context = $this->createOrderContext();

        $this->pay($context)->assertRedirect();
        $gatewayPayment = GatewayPayment::firstOrFail();

        $this->assertSame('abliner', $gatewayPayment->gateway);
        $this->assertSame('dep-1', $gatewayPayment->provider_transaction_id);

        Http::assertSent(function (HttpRequest $request) use ($gatewayPayment) {
            if (! str_ends_with($request->url(), '/api/v1/deposits')) {
                return false;
            }

            $timestamp = $request->header('x-abliner-timestamp')[0] ?? '';

            return $request['amount'] === 45000
                && $request['method'] === 'mobile'
                && $request['currency'] === 'TZS'
                && $request['phone'] === '255712345678'
                && $request['reference'] === $gatewayPayment->external_id
                && $request->hasHeader('Authorization', 'Bearer tsl_live_key')
                && $request->hasHeader('Idempotency-Key')
                && hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->body(), self::SECRET), $request->header('x-abliner-signature')[0] ?? '');
        });
    }

    public function test_signed_webhook_triggers_a_check_and_confirms_the_order(): void
    {
        $this->fakeAbliner('completed');
        $context = $this->createOrderContext();
        $this->pay($context);

        $this->webhook(GatewayPayment::firstOrFail())->assertOk();

        $payment = Payment::firstOrFail();
        $this->assertSame('approved', $payment->status);
        $this->assertSame('abliner', $payment->payment_method);
        $this->assertSame('confirmed', $context['order']->fresh()->status);
    }

    public function test_forged_or_stale_webhooks_are_ignored(): void
    {
        $this->fakeAbliner('completed');
        $context = $this->createOrderContext();
        $this->pay($context);
        $gatewayPayment = GatewayPayment::firstOrFail();

        $this->webhook($gatewayPayment, signature: str_repeat('a', 64))->assertOk();
        $this->webhook($gatewayPayment, timestamp: time() - 3600)->assertOk();

        $this->assertSame(0, Payment::count());
        $this->assertSame('pending', $gatewayPayment->fresh()->status);
    }

    public function test_failed_status_marks_the_payment_failed(): void
    {
        $this->fakeAbliner('failed');
        $context = $this->createOrderContext();
        $this->pay($context);

        $gatewayPayment = app(GatewayPaymentService::class)->refresh(GatewayPayment::firstOrFail(), force: true);

        $this->assertSame('failed', $gatewayPayment->status);
        $this->assertSame(0, Payment::count());
    }

    public function test_card_is_charged_in_usd_and_waits_on_our_page(): void
    {
        $this->fakeAbliner(paymentUrl: 'https://pay.abliner.net/c/abc');
        $context = $this->createOrderContext();

        $this->pay($context, 'abliner_card')->assertRedirect();
        $gatewayPayment = GatewayPayment::firstOrFail();

        $this->assertSame('abliner_card', $gatewayPayment->gateway);
        $this->assertSame('18.00', $gatewayPayment->charged_amount);
        $this->assertSame('USD', $gatewayPayment->charged_currency);
        $this->assertSame('https://pay.abliner.net/c/abc', $gatewayPayment->redirect_url);

        Http::assertSent(fn (HttpRequest $request) => str_ends_with($request->url(), '/api/v1/deposits')
            && $request['method'] === 'card'
            && $request['currency'] === 'USD'
            && (float) $request['amount'] === 18.0);

        $this->actingAs($context['user'])
            ->get(route('user.payments.mobile.show', [$context['order'], $gatewayPayment]))
            ->assertOk()
            ->assertSee('https://pay.abliner.net/c/abc', false)
            ->assertSee('Pay by card');
    }

    public function test_card_without_a_link_is_refused(): void
    {
        $this->fakeAbliner(paymentUrl: 'http://insecure.example/pay');
        $context = $this->createOrderContext();

        $this->pay($context, 'abliner_card')->assertSessionHas('error');
        $this->assertSame('failed', GatewayPayment::firstOrFail()->status);
    }

    public function test_needs_both_keys_and_its_own_switch(): void
    {
        $gateways = app(GatewayPaymentService::class);
        $this->assertTrue($gateways->gateway('abliner')->isEnabled());
        $this->assertTrue($gateways->gateway('abliner_card')->isEnabled());

        config(['payments.gateways.abliner.webhook_secret' => null]);
        $this->assertFalse($gateways->gateway('abliner')->isEnabled());
        $this->assertFalse($gateways->gateway('abliner_card')->isEnabled());

        config(['payments.gateways.abliner.webhook_secret' => self::SECRET, 'payments.gateways.abliner_card.enabled' => false]);
        $this->assertTrue($gateways->gateway('abliner')->isEnabled());
        $this->assertFalse($gateways->gateway('abliner_card')->isEnabled());
    }

    public function test_checkout_lists_mobile_money_and_card(): void
    {
        $context = $this->createOrderContext();

        $this->actingAs($context['user'])->get(route('user.payments.create', $context['order']))
            ->assertOk()
            ->assertSee('Pay instantly with mobile money')
            ->assertSee('Pay by card (Visa / Mastercard)')
            ->assertSee('USD 18.00');
    }
}
