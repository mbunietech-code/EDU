<?php

namespace App\Http\Controllers\Hub;

use App\Http\Controllers\Controller;
use App\Models\GatewayPayment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentChannel;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Services\Payments\ClickPesaBillPayGateway;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayPaymentService;
use App\Services\Payments\PaymentChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Signed partner API for direct Mbunie AI (mbunie.tech) checkout.
 * Mbunie AI shows the enabled Hub payment channels, starts the payment here,
 * and polls the result. Every order/payment/subscription belongs to this Hub
 * so all revenue appears in Hub reports and gateways stay in one place.
 */
class MbunieAiPaymentController extends Controller
{
    public function __construct(
        protected PaymentChannelService $channels,
        protected GatewayPaymentService $gateways,
    ) {
    }

    public function options(Request $request): JsonResponse
    {
        $this->authorizePartner($request);

        $product = $this->mbunieProduct();
        if (! $product) {
            return response()->json(['error' => 'Mbunie AI product is not published yet.'], 409);
        }

        $plans = $product->plans()
            ->where('status', 'active')
            ->whereNotNull('mbunie_plan_code')
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (Plan $plan) => $this->planRow($plan))
            ->values();

        $channels = $this->channels->available()
            ->map(fn (PaymentChannel $channel) => $this->channelRow($channel))
            ->values();

        return response()->json([
            'product' => ['id' => $product->id, 'name' => $product->name, 'currency' => 'TZS'],
            'plans' => $plans,
            'channels' => $channels,
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        $this->authorizePartner($request);

        $data = $request->validate([
            'plan' => ['required', 'string', 'max:40'],
            'channel' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:160'],
            'country' => ['nullable', 'string', 'max:80'],
        ]);

        $product = $this->mbunieProduct();
        if (! $product) {
            return response()->json(['error' => 'Mbunie AI product is not published yet.'], 409);
        }
        $plan = $product->plans()
            ->where('status', 'active')
            ->where('mbunie_plan_code', strtolower($data['plan']))
            ->first();
        if (! $plan) {
            return response()->json(['error' => 'That Mbunie AI plan is not available.'], 422);
        }
        if ((float) $plan->price <= 0 || strtolower((string) $plan->mbunie_plan_code) === 'free') {
            return response()->json(['error' => 'The Free plan is included automatically and does not need payment.'], 422);
        }

        $channel = $this->channels->find($data['channel']);
        if (! $channel) {
            return response()->json(['error' => 'That payment method is not available right now.'], 422);
        }

        $email = strtolower(trim($data['email']));
        $user = User::where('email', $email)->first();
        if (! $user) {
            $user = User::create([
                'name' => trim((string) ($data['name'] ?? '')) ?: strstr($email, '@', true),
                'email' => $email,
                'password' => Str::random(48),
                'status' => 'active',
                'is_admin' => false,
                'country' => trim((string) ($data['country'] ?? '')) ?: null,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
        }
        if ($user->status !== null && $user->status !== 'active') {
            return response()->json(['error' => 'This MbunieHub account is not active.'], 403);
        }

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => $this->orderNumber(),
            'product_id' => $product->id,
            'plan_id' => $plan->id,
            'amount' => $plan->price,
            'status' => 'pending',
        ]);

        if ($channel->flow() === 'manual') {
            $payment = Payment::create([
                'order_id' => $order->id,
                'user_id' => $user->id,
                'amount' => $order->amount,
                'payment_method' => $channel->network ?: 'manual',
                'transaction_reference' => trim((string) ($data['reference'] ?? '')) ?: $order->order_number,
                'status' => 'pending',
                'admin_note' => 'Mbunie AI direct checkout (mbunie.tech). Wait for admin approval.',
            ]);

            return response()->json([
                'status' => 'pending_approval',
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'payment_id' => $payment->id,
                'hub_user_id' => $user->id,
                'channel' => $channel->code,
                'plan' => $this->planRow($plan),
                'amount' => (float) $order->amount,
                'currency' => 'TZS',
                'reference' => $order->order_number,
                'manual' => $this->manualDetails($channel),
            ]);
        }

        try {
            $gatewayPayment = $this->channels->start($order, $user, $channel, [
                'phone' => $data['phone'] ?? null,
                'name' => $data['name'] ?? null,
            ], true);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?: 'Check your payment details.',
                                     'errors' => $e->errors()], 422);
        } catch (GatewayException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Could not start this payment. Please try another method.'], 500);
        }

        $gatewayPayment = $gatewayPayment->fresh();
        $controlNumber = $channel->gateway === 'clickpesa_billpay' ? $gatewayPayment->provider_transaction_id : null;
        $steps = $controlNumber
            ? ClickPesaBillPayGateway::steps($channel->network, (string) $controlNumber, (float) $order->amount)
            : [];

        return response()->json([
            'status' => $gatewayPayment->status,
            'gateway_payment_id' => $gatewayPayment->id,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'external_id' => $gatewayPayment->external_id,
            'hub_user_id' => $user->id,
            'channel' => $channel->code,
            'plan' => $this->planRow($plan),
            'amount' => (float) $order->amount,
            'currency' => 'TZS',
            'message' => $gatewayPayment->message,
            'redirect_url' => $gatewayPayment->redirect_url,
            'control_number' => $controlNumber,
            'steps' => $steps,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $this->authorizePartner($request);

        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'hub_user_id' => ['required', 'integer'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $order = Order::with(['plan', 'subscription.plan', 'user', 'product'])->find((int) $data['order_id']);
        if (! $order || (int) $order->user_id !== (int) $data['hub_user_id']
            || strtolower((string) $order->user?->email) !== strtolower(trim($data['email']))) {
            return response()->json(['error' => 'Order not found.'], 404);
        }

        $gatewayPayment = GatewayPayment::where('order_id', $order->id)->latest('id')->first();
        if ($gatewayPayment && $gatewayPayment->isPending()) {
            try {
                $gatewayPayment = $this->gateways->refresh($gatewayPayment);
            } catch (Throwable $e) {
                report($e);
            }
        }
        $payment = $order->payments()->latest('id')->first();
        $order->refresh()->load(['plan', 'subscription.plan']);

        $entitlement = $this->entitlement($order);
        $status = 'pending';
        $message = '';
        if ($order->status === 'confirmed' || $entitlement) {
            $status = 'success';
            $message = 'Payment confirmed.';
        } elseif ($order->status === 'cancelled') {
            $status = 'cancelled';
            $message = 'This order was cancelled.';
        } elseif ($payment && $payment->status === 'rejected') {
            $status = 'failed';
            $message = $payment->admin_note ?: 'Payment was rejected.';
        } elseif ($gatewayPayment && $gatewayPayment->status === 'failed') {
            $status = 'failed';
            $message = $gatewayPayment->message ?: 'Payment failed.';
        } elseif ($payment && $payment->status === 'pending') {
            $status = 'pending_approval';
            $message = 'Payment is waiting for admin approval.';
        } elseif ($gatewayPayment && in_array($gatewayPayment->status, ['expired', 'cancelled'], true)) {
            $status = 'failed';
            $message = $gatewayPayment->message ?: 'Payment expired.';
        } elseif ($gatewayPayment && $gatewayPayment->status === 'pending') {
            $message = 'Waiting for payment confirmation.';
        }

        return response()->json([
            'status' => $status,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'order_status' => $order->status,
            'payment_status' => $payment?->status,
            'gateway_status' => $gatewayPayment?->status,
            'message' => $message,
            'plan' => $order->plan ? $this->planRow($order->plan) : null,
            'entitlement' => $entitlement,
        ]);
    }

    public function reference(Request $request): JsonResponse
    {
        $this->authorizePartner($request);

        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'hub_user_id' => ['required', 'integer'],
            'email' => ['required', 'email', 'max:255'],
            'reference' => ['required', 'string', 'max:160'],
        ]);

        $order = Order::with('user')->find((int) $data['order_id']);
        if (! $order || (int) $order->user_id !== (int) $data['hub_user_id']
            || strtolower((string) $order->user?->email) !== strtolower(trim($data['email']))) {
            return response()->json(['error' => 'Order not found.'], 404);
        }
        $payment = $order->payments()->where('status', 'pending')->latest('id')->first();
        if (! $payment) {
            return response()->json(['error' => 'There is no pending manual payment for this order.'], 404);
        }
        $payment->update(['transaction_reference' => trim($data['reference'])]);

        return response()->json(['ok' => true, 'payment_id' => $payment->id]);
    }

    private function authorizePartner(Request $request): void
    {
        abort_unless($request->attributes->get('hub_source') === 'mbunie', 403, 'Unauthorized partner.');
    }

    private function mbunieProduct(): ?Product
    {
        return Product::where('slug', 'mbunie-ai')->where('status', 'published')->first()
            ?: Product::where('name', 'Mbunie AI')->where('status', 'published')->first();
    }

    private function planRow(Plan $plan): array
    {
        return [
            'id' => $plan->id,
            'code' => $plan->mbunie_plan_code,
            'name' => $plan->name,
            'price' => (float) $plan->price,
            'currency' => 'TZS',
            'duration_days' => $plan->duration_days,
            'duration_label' => $plan->durationLabel(),
        ];
    }

    private function channelRow(PaymentChannel $channel): array
    {
        return [
            'code' => $channel->code,
            'name' => $channel->name,
            'description' => $channel->description,
            'kind' => $channel->kind,
            'gateway' => $channel->gateway,
            'network' => $channel->network,
            'flow' => $channel->flow(),
            'needs_phone' => $channel->needsPhone(),
            'needs_name' => $channel->needsName(),
            'one_click' => $channel->isOneClick(),
            'manual' => $channel->flow() === 'manual' ? $this->manualDetails($channel) : null,
        ];
    }

    private function manualDetails(PaymentChannel $channel): array
    {
        $methods = $this->channels->qrMethods();
        if ($channel->network && isset($methods[$channel->network])) {
            $method = $methods[$channel->network];

            return [
                'name' => $method->name,
                'account_number' => $method->account_number,
                'instructions' => $method->instructions,
                'qr_url' => $method->qrImageUrl(),
            ];
        }
        if (! $channel->network) {
            return [
                'methods' => collect($methods)->map(fn ($method) => [
                    'code' => $method->code,
                    'name' => $method->name,
                    'account_number' => $method->account_number,
                    'instructions' => $method->instructions,
                    'qr_url' => $method->qrImageUrl(),
                ])->values()->all(),
            ];
        }

        return [];
    }

    private function entitlement(Order $order): ?array
    {
        $subscription = $order->subscription;
        $plan = $subscription?->plan ?: $order->plan;
        $code = (string) ($plan?->mbunie_plan_code ?? '');
        if (! $subscription || $code === '' || ! in_array($subscription->status, ['active', 'expiring_soon'], true)) {
            return null;
        }

        return [
            'plan' => $code,
            'plan_name' => $plan->name,
            'starts_at' => $subscription->start_date?->toDateString(),
            'expires_at' => $subscription->expiry_date?->toDateString(),
            'subscription_id' => (string) $subscription->id,
        ];
    }

    private function orderNumber(): string
    {
        do {
            $number = 'MBA-'.strtoupper(Str::random(6));
        } while (Order::where('order_number', $number)->exists());

        return $number;
    }
}
