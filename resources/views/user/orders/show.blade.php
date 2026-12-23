<x-layouts.user title="Order {{ $order->order_number }}" header="Order {{ $order->order_number }}">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Order {{ $order->order_number }}</h1>
            <p class="mt-1 text-sm text-gray-500">
                Placed on {{ $order->created_at->format('d M Y H:i') }}
                @if ($order->renewsOrder)
                    · Renewal of <a href="{{ route('user.orders.show', $order->renewsOrder) }}" class="mbui-anchor">{{ $order->renewsOrder->order_number }}</a>
                @endif
            </p>
        </div>
        <div class="flex items-center gap-3">
            @if ($order->isConfirmed())
                <a href="{{ route('user.orders.receipt', $order) }}" class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 12m0 0l4.5-4.5M12 12V3" />
                    </svg>
                    Download Receipt
                </a>
            @endif
            <x-mbui.status-badge :status="$order->displayStatus()" :label="$order->displayStatusLabel()" />
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <x-mbui.card>
                <h2 class="mbui-section-label">Order summary</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2 text-sm">
                    <div>
                        <dt class="mbui-section-label">{{ $order->isToolOrder() ? 'Tool' : 'Product' }}</dt>
                        <dd class="mt-1 font-medium text-gray-900">{{ $order->itemName() }}</dd>
                    </div>
                    <div>
                        <dt class="mbui-section-label">Plan</dt>
                        <dd class="mt-1 font-medium text-gray-900">{{ $order->plan ? $order->plan->name . ' (' . $order->plan->durationLabel() . ')' : '-' }}</dd>
                    </div>
                    <div>
                        <dt class="mbui-section-label">Amount</dt>
                        <dd class="mt-1 font-bold text-gray-900">TZS {{ number_format($order->amount) }}</dd>
                        <x-currency-conversion :amount="$order->amount" class="mt-1 text-xs font-semibold text-gray-600" />
                    </div>
                    <div>
                        <dt class="mbui-section-label">Status</dt>
                        <dd class="mt-1"><x-mbui.status-badge :status="$order->displayStatus()" :label="$order->displayStatusLabel()" /></dd>
                    </div>
                </dl>
            </x-mbui.card>

            {{-- Renew didn't go through (OrderController::renewFailed): ask for a new order instead of an error page. --}}
            @if (session('renew_failed') && $order->product)
                @php
                    $newOrderUrl = match (true) {
                        $order->product->isVpn() => \App\Models\Product::vpnStoreUrl(),
                        $order->product->status === 'published' => route('user.orders.create', ['product' => $order->product, 'plan' => $order->plan_id]),
                        default => route('public.products.index'),
                    };
                @endphp
                <div id="renew-failed" class="flex flex-col gap-3 rounded-lg border border-gray-200 bg-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="text-sm text-gray-900">
                        <p class="font-semibold">We couldn't renew this order. Please place a new order for {{ $order->product->name }}.</p>
                        <p class="mt-1">Hatukuweza kurenew oda hii. Tafadhali tengeneza oda mpya ya {{ $order->product->name }}.</p>
                        <p class="mt-1 text-xs text-gray-700">{{ session('renew_failed') }}</p>
                    </div>
                    <a href="{{ $newOrderUrl }}" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Create new order</a>
                </div>
            @endif

            @if ($renewedBy)
                <div class="rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-800">
                    This order was renewed by <a href="{{ route('user.orders.show', $renewedBy) }}" class="font-semibold underline">{{ $renewedBy->order_number }}</a>; your access continues there.
                </div>
            @elseif ($pendingRenewal)
                <div id="renew" class="flex flex-col gap-3 rounded-lg border border-gray-200 bg-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-gray-900">Your renewal <strong>{{ $pendingRenewal->order_number }}</strong> is waiting for payment.</p>
                    <a href="{{ route('user.payments.create', $pendingRenewal) }}" class="inline-flex shrink-0 items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Pay for renewal</a>
                </div>
            @elseif ($renewPlans->isNotEmpty())
                @php $endsAt = $order->serviceEndsAt(); @endphp
                <div id="renew" class="mbui-card p-6">
                    <h2 class="mbui-section-label">Renew</h2>
                    <p class="mt-2 text-sm text-gray-600">
                        @if ($endsAt && $endsAt->isPast())
                            Your access ended on {{ $endsAt->format('d M Y') }}. Renew to switch it back on.
                        @else
                            Your access ends {{ $endsAt ? 'on '.$endsAt->format('d M Y') : 'soon' }}. Renew now and the new time is added after that date, so you lose nothing.
                        @endif
                    </p>
                    <form method="POST" action="{{ route('user.orders.renew', $order) }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                        @csrf
                        <div class="min-w-0 flex-1">
                            <label for="renew_plan" class="mbui-label">Plan</label>
                            <select id="renew_plan" name="plan_id" class="mbui-input mt-1">
                                @foreach ($renewPlans as $p)
                                    <option value="{{ $p->id }}" @selected($p->id === $order->plan_id)>{{ $p->name }} ({{ $p->durationLabel() }}) · TZS {{ number_format($p->price) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Renew now</button>
                    </form>
                </div>
            @endif

            @if ($order->isToolOrder())
                <x-mbui.card>
                    <h2 class="mbui-section-label">Tool access</h2>
                    @if (! $order->isConfirmed())
                        <p class="mt-3 text-sm text-gray-600">Once your payment is approved, your product key for {{ $order->tool->name }} will appear here automatically.</p>
                    @else
                        <div class="mt-4 rounded-lg border border-gray-200 bg-gray-100 p-4">
                            <p class="text-sm font-semibold text-gray-900">Payment approved</p>
                            <div class="mt-3">
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-700">Product key</p>
                                @if ($order->tool->license_key)
                                    <p class="mt-1 select-all break-all rounded-lg border border-gray-200 bg-white px-3 py-2 font-mono text-sm text-gray-900">{{ $order->tool->license_key }}</p>
                                @else
                                    <p class="mt-1 text-sm text-gray-500">The key will be available here once the seller releases it.</p>
                                @endif
                            </div>
                            @if ($order->tool->primaryDownload)
                                <a href="{{ route('user.orders.download-tool', $order) }}" class="mt-4 inline-flex items-center gap-2 rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-500">
                                    Download {{ $order->tool->primaryDownload->file_filename }}
                                </a>
                            @endif
                        </div>
                    @endif
                </x-mbui.card>
            @endif

            @if ($order->product?->isVpn())
                <x-mbui.card>
                    <h2 class="mbui-section-label">Mbunie VPN</h2>
                    @if (! $order->isConfirmed())
                        <p class="mt-3 text-sm text-gray-600">Your VPN starts automatically as soon as your payment is confirmed. This page updates with your app download and sign-in steps.</p>
                    @elseif ($order->vpn_activated_at)
                        <div class="mt-4 rounded-lg border border-gray-200 bg-gray-100 p-4">
                            <p class="text-sm font-semibold text-gray-900">VPN active{{ $order->vpn_expires_at ? ' until '.$order->vpn_expires_at->format('d M Y H:i') : '' }}</p>
                            <div class="mt-4 flex flex-wrap items-center gap-5">
                                <img src="{{ rtrim(config('services.mvpn.url'), '/') }}/download/qr.svg" alt="QR code to download Mbunie VPN" class="h-36 w-36 rounded-lg border border-gray-200 bg-white p-1">
                                <div class="space-y-2 text-sm text-gray-900">
                                    <p class="font-medium">Get the app</p>
                                    <div class="flex flex-wrap gap-2">
                                        <a href="{{ config('services.mvpn.download_android') }}" class="inline-flex items-center gap-2 rounded-lg bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-500">
                                            <svg width="18" height="18" viewBox="0 0 64 64" aria-hidden="true"><g fill="currentColor"><path d="M17 26a15 13 0 0 1 30 0z"/><rect x="17" y="28" width="30" height="21" rx="3"/><rect x="10" y="28" width="5" height="16" rx="2.5"/><rect x="49" y="28" width="5" height="16" rx="2.5"/><rect x="23" y="46" width="5" height="11" rx="2.5"/><rect x="36" y="46" width="5" height="11" rx="2.5"/></g></svg>
                                            Android
                                        </a>
                                        <a href="{{ config('services.mvpn.download_windows') }}" class="inline-flex items-center gap-2 rounded-lg bg-gray-900 px-3 py-2 text-sm font-semibold text-white hover:bg-gray-500">
                                            <svg width="16" height="16" viewBox="0 0 64 64" aria-hidden="true"><path fill="currentColor" d="M6 12.2 27 9.3v20.3H6zM29.4 9 58 5v24.6H29.4zM6 32h21v20.3L6 49.4zM29.4 32H58v26.6l-28.6-4z"/></svg>
                                            Windows
                                        </a>
                                    </div>
                                    <p class="text-xs text-gray-700">Scan the QR on your phone to open the download page, or <a href="{{ rtrim(config('services.mvpn.url'), '/') }}/download" class="font-semibold underline">see all platforms</a>.</p>
                                </div>
                            </div>
                            <ol class="mt-4 list-decimal space-y-1 pl-5 text-sm text-gray-900">
                                <li>Install and open Mbunie VPN.</li>
                                <li>Sign in with this account's email ({{ auth()->user()->email }}); we send you a one-time code.</li>
                                <li>Tap <strong>Connect</strong>.</li>
                            </ol>
                            <p class="mt-3 text-sm text-gray-900">To renew or buy more time, go to <a href="{{ \App\Models\Product::vpnStoreUrl() }}" class="font-semibold underline">vpn.mbuniehub.com</a>.</p>
                        </div>
                    @else
                        <div class="mt-4 rounded-lg border border-gray-200 bg-gray-100 p-4">
                            <p class="text-sm font-semibold text-gray-900">Activating your VPN…</p>
                            <p class="mt-1 text-sm text-gray-700">Your payment is confirmed. We are switching on your VPN and retry automatically every few minutes; nothing else to do. If this takes more than 30 minutes, contact support with order #{{ $order->order_number }}.</p>
                        </div>
                    @endif
                </x-mbui.card>
            @endif

            @if ($order->isSoftware())
                <x-mbui.card>
                    <h2 class="mbui-section-label">Software delivery</h2>
                    @if (! $order->isConfirmed())
                        <p class="mt-3 text-sm text-gray-600">Once your payment is approved, your product key and the software download will be revealed here. Access opens for {{ config('software.access_minutes') }} minutes.</p>
                    @elseif ($order->softwareAccessActive())
                        <div class="mt-4 rounded-lg border border-gray-200 bg-gray-100 p-4">
                            <p class="text-sm font-semibold text-gray-900">Access active until {{ $order->software_access_expires_at->format('d M Y H:i') }}</p>
                            <div class="mt-3">
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-700">Product key</p>
                                @if ($order->product->software_key)
                                    <p class="mt-1 select-all break-all rounded-lg border border-gray-200 bg-white px-3 py-2 font-mono text-sm text-gray-900">{{ $order->product->software_key }}</p>
                                @else
                                    <p class="mt-1 text-sm text-gray-500">The key will be available here once the seller releases it.</p>
                                @endif
                            </div>
                            @if ($order->product->software_file)
                                <a href="{{ route('user.orders.download-software', $order) }}" class="mt-4 inline-flex items-center gap-2 rounded-lg bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-500">
                                    Download {{ $order->product->software_filename ?? 'software' }}
                                </a>
                            @endif
                            <p class="mt-3 text-xs text-gray-700">Download now. Access closes automatically {{ $order->software_access_expires_at->diffForHumans() }}.</p>
                        </div>
                    @elseif ($order->softwareAccessLocked())
                        <div class="mt-4 rounded-lg border border-gray-200 bg-gray-100 p-4">
                            <p class="text-sm font-semibold text-gray-900">Access expired</p>
                            <p class="mt-1 text-sm text-gray-700">The {{ config('software.access_minutes') }}-minute access window has closed. Contact support to re-open your download.</p>
                        </div>
                    @endif
                </x-mbui.card>
            @endif

            @if ($order->payment_instructions)
                <x-mbui.card>
                    <h2 class="mbui-section-label">Payment instructions</h2>
                    <p class="mt-3 text-sm whitespace-pre-line text-gray-700">{{ $order->payment_instructions }}</p>
                </x-mbui.card>
            @endif

            @if ($order->isConfirmed() && $order->plan?->mbunie_plan_code && $order->subscription)
                <x-mbui.card>
                    <h2 class="mbui-section-label">Mbunie AI</h2>
                    <p class="mt-3 text-sm text-gray-600">Your <strong>{{ $order->plan->name }}</strong> plan is active on Mbunie AI until {{ $order->subscription->expiry_date->format('d M Y') }}. Sign in with this MbunieHub account — no separate password is needed.</p>
                    <a href="{{ \App\Services\MbunieAiSync::launchUrl() }}" class="mt-4 inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Open Mbunie AI</a>
                    <p class="mt-2 text-xs text-gray-500">If the button does not sign you in automatically, open mbunie.tech and choose Sign in with MbunieHub using this account's email.</p>
                </x-mbui.card>
            @endif

            @if ($order->subscription)
                <x-mbui.card>
                    <h2 class="mbui-section-label">Linked subscription</h2>
                    <div class="mt-3">
                        <a href="{{ route('user.subscriptions.show', $order->subscription) }}" class="mbui-anchor text-sm">
                            Subscription #{{ $order->subscription->id }} &rarr;
                        </a>
                        <span class="ml-2"><x-mbui.status-badge :status="$order->subscription->status" /></span>
                    </div>
                </x-mbui.card>
            @endif

            <div>
                <h2 class="mbui-section-label">Payments</h2>
                @foreach ($order->payments as $payment)
                    <div class="mt-3 mbui-card p-4 flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-900">Payment via {{ $payment->paymentMethodLabel() }}</p>
                            <p class="text-xs text-gray-500">Ref: {{ $payment->transaction_reference }} &middot; {{ $payment->created_at->format('d M Y H:i') }}</p>
                        </div>
                        <div class="flex items-center gap-3">
                            <x-mbui.status-badge :status="$payment->status" />
                            <a href="{{ route('user.payments.show', $payment) }}" class="mbui-anchor text-sm">View</a>
                        </div>
                    </div>
                @endforeach
                @if ($order->isPending())
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <a href="{{ route('user.payments.create', $order) }}" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                            Make payment
                        </a>
                        @if ($order->canBeCancelledByCustomer())
                            <form method="POST" action="{{ route('user.orders.cancel', $order) }}"
                                  onsubmit="return confirm('Cancel this order? This cannot be undone.');">
                                @csrf
                                <button type="submit" class="inline-flex items-center justify-center rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-600 hover:bg-red-50">
                                    Cancel order
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        <div>
            <div class="mbui-card p-6">
                <h2 class="mbui-section-label">Next steps</h2>
                <ol class="mt-4 space-y-4 text-sm text-gray-600">
                    <li>
                        <span class="font-semibold text-gray-900">1. Make payment</span><br>
                        Follow your preferred payment method and keep the reference.
                    </li>
                    <li>
                        <span class="font-semibold text-gray-900">2. Upload proof</span><br>
                        Submit the proof image with the transaction reference.
                    </li>
                    <li>
                        <span class="font-semibold text-gray-900">3. Wait for approval</span><br>
                        Our team verifies and activates your subscription.
                    </li>
                </ol>
            </div>
        </div>
    </div>

</x-layouts.user>
