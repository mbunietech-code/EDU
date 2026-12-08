@php
    $retryTab = ['clickpesa_card' => 'card', 'snippe_card' => 'card', 'abliner_card' => 'card', 'paypal' => 'paypal'][$gatewayPayment->gateway] ?? 'mobile';
    // The ClickPesa card form is shown inside this page.
    $embedded = $gatewayPayment->gateway === 'clickpesa_card'
        && $gatewayPayment->isPending()
        && filled($gatewayPayment->redirect_url);
    $isBill = $gatewayPayment->gateway === 'clickpesa_billpay';
@endphp

<x-layouts.user title="Confirm Payment" header="Confirm Payment">

    <div class="mx-auto mt-6 {{ $embedded ? 'max-w-2xl' : 'max-w-lg' }}">
        <div class="mbui-card p-6 text-center"
            x-data="{
                status: @js($gatewayPayment->status),
                message: @js($gatewayPayment->message),
                timer: null,
                async poll() {
                    try {
                        const res = await fetch(@js(route('user.payments.mobile.status', [$order, $gatewayPayment])), { headers: { 'Accept': 'application/json' } });
                        if (! res.ok) return;
                        const data = await res.json();
                        this.status = data.status;
                        this.message = data.message;
                        if (data.redirect) { clearInterval(this.timer); setTimeout(() => window.location.href = data.redirect, 1500); }
                        if (data.status === 'failed') clearInterval(this.timer);
                    } catch (e) {}
                },
                init() {
                    if (this.status === 'pending' || this.status === 'expired') this.timer = setInterval(() => this.poll(), 4000);
                },
            }">

            <template x-if="status === 'pending'">
                <div>
                    @unless ($embedded || $isBill)
                        <div class="mx-auto h-12 w-12 animate-spin rounded-full border-4 border-indigo-200 border-t-indigo-600"></div>
                    @endunless
                    @if ($embedded)
                        {{-- The provider's secure form, inside our own page. --}}
                        <h1 class="text-lg font-semibold text-gray-900">Complete your payment</h1>
                        <p class="mt-1 text-sm text-gray-600">
                            Pay <span class="font-semibold">{{ $gatewayPayment->charged_currency ?: 'TZS' }} {{ number_format((float) ($gatewayPayment->charged_amount ?: $gatewayPayment->amount), $gatewayPayment->charged_currency === 'USD' ? 2 : 0) }}</span>
                            in the secure {{ $gatewayLabel }} form below. This page confirms your order by itself.
                        </p>
                        <div class="mt-4 overflow-hidden rounded-lg border border-gray-200 bg-white">
                            <iframe src="{{ $gatewayPayment->redirect_url }}" title="{{ $gatewayLabel }} secure payment form"
                                class="block h-[640px] w-full" allow="payment" referrerpolicy="no-referrer-when-downgrade"></iframe>
                        </div>
                        <p class="mt-2 text-xs text-gray-400">Form not loading? <a href="{{ $gatewayPayment->redirect_url }}" target="_blank" rel="noopener" class="mbui-anchor">Open it in a new tab</a>.</p>
                    @elseif ($gatewayPayment->gateway === 'clickpesa_card')
                        <h1 class="mt-5 text-lg font-semibold text-gray-900">Confirming your payment</h1>
                        <p class="mt-2 text-sm text-gray-600">{{ $gatewayLabel }} is confirming your payment. Keep this page open: your order is confirmed here automatically.</p>
                    @elseif ($gatewayPayment->gateway === 'paypal')
                        <h1 class="mt-5 text-lg font-semibold text-gray-900">Confirming your PayPal payment</h1>
                        <p class="mt-2 text-sm text-gray-600">
                            PayPal is finalising your payment of
                            <span class="font-semibold">{{ $gatewayPayment->charged_currency }} {{ number_format((float) $gatewayPayment->charged_amount, 2) }}</span>.
                            You can leave this page; your order is confirmed automatically once PayPal finishes.
                        </p>
                    @elseif (in_array($gatewayPayment->gateway, ['snippe_card', 'abliner_card'], true))
                        <h1 class="mt-5 text-lg font-semibold text-gray-900">{{ $gatewayPayment->gateway === 'abliner_card' ? 'Pay by card' : 'Confirming your card payment' }}</h1>
                        <p class="mt-2 text-sm text-gray-600">
                            @if ($gatewayPayment->gateway === 'abliner_card')
                                Open the secure card page and pay
                            @else
                                {{ $gatewayLabel }} is finalising your payment of
                            @endif
                            <span class="font-semibold">{{ $gatewayPayment->charged_currency ?: 'TZS' }} {{ number_format((float) ($gatewayPayment->charged_amount ?: $gatewayPayment->amount), $gatewayPayment->charged_currency === 'USD' ? 2 : 0) }}</span>.
                            Keep this page open or leave it; your order is confirmed automatically once the payment finishes.
                        </p>
                        <a href="{{ $gatewayPayment->redirect_url }}" @if ($gatewayPayment->gateway === 'abliner_card') target="_blank" rel="noopener" @endif class="mt-4 inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">{{ $gatewayPayment->gateway === 'abliner_card' ? 'Pay by card (opens a new tab)' : 'Open the secure card page' }}</a>
                    @elseif ($isBill)
                        <h1 class="text-lg font-semibold text-gray-900">Pay with {{ $gatewayPayment->network }}</h1>
                        <p class="mt-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Control number</p>
                        <p class="mt-1 select-all font-mono text-2xl font-bold text-gray-900">{{ $gatewayPayment->provider_transaction_id }}</p>
                        <p class="mt-1 text-sm text-gray-600">Amount: <span class="font-semibold text-gray-900">TZS {{ number_format((float) $gatewayPayment->amount) }}</span></p>
                        <ol class="mt-4 list-decimal space-y-1.5 rounded-lg border border-gray-200 bg-gray-50 py-3 pl-8 pr-4 text-left text-sm text-gray-700">
                            @foreach (\App\Services\Payments\ClickPesaBillPayGateway::steps($gatewayPayment->network, (string) $gatewayPayment->provider_transaction_id, (float) $gatewayPayment->amount) as $step)
                                <li>{{ $step }}</li>
                            @endforeach
                        </ol>
                    @else
                        <h1 class="mt-5 text-lg font-semibold text-gray-900">Check your phone</h1>
                        <p class="mt-2 text-sm text-gray-600">
                            A payment request of <span class="font-semibold">TZS {{ number_format($gatewayPayment->amount) }}</span>
                            was sent to <span class="font-mono font-semibold">{{ $gatewayPayment->phone }}</span>.
                            Enter your mobile money PIN to approve it.
                        </p>
                    @endif
                    <p class="mt-3 text-xs text-gray-400">
                        @if ($isBill)
                            This page updates by itself. You can come back to this number from your order within a day.
                        @else
                            This page updates by itself. The request expires after about {{ $timeoutMinutes }} minutes.
                        @endif
                    </p>
                </div>
            </template>

            <template x-if="status === 'success'">
                <div>
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-2xl text-gray-700">&#10003;</div>
                    <h1 class="mt-5 text-lg font-semibold text-gray-900">Payment received</h1>
                    <p class="mt-2 text-sm text-gray-600">Thank you! Your order is confirmed. Taking you to your order...</p>
                </div>
            </template>

            <template x-if="status === 'failed'">
                <div>
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-100 text-2xl text-red-600">&#10005;</div>
                    <h1 class="mt-5 text-lg font-semibold text-gray-900">Payment not completed</h1>
                    <p class="mt-2 text-sm text-gray-600" x-text="message || 'The payment was cancelled or declined.'"></p>
                    <a href="{{ route('user.payments.create', [$order, 'tab' => $retryTab]) }}" class="mt-5 inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Try again</a>
                </div>
            </template>

            <template x-if="status === 'expired'">
                <div>
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-2xl text-gray-700">!</div>
                    <h1 class="mt-5 text-lg font-semibold text-gray-900">No confirmation yet</h1>
                    <p class="mt-2 text-sm text-gray-600">We did not get a reply in time. If money left your account, keep this page open for a moment: it is still checking. Otherwise, try again.</p>
                    <a href="{{ route('user.payments.create', [$order, 'tab' => $retryTab]) }}" class="mt-5 inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Try again</a>
                </div>
            </template>

            <p class="mt-6 text-xs text-gray-400">Paid via {{ $gatewayLabel }} &middot; Ref {{ $gatewayPayment->external_id }}</p>
        </div>

        <p class="mt-4 text-center text-sm"><a href="{{ route('user.orders.show', $order) }}" class="mbui-anchor">Back to order</a></p>
    </div>

</x-layouts.user>
