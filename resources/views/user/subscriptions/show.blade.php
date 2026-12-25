<x-layouts.user title="Subscription #{{ $subscription->id }}" header="Subscription details">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">{{ $subscription->product->name }}</h1>
            <p class="mt-1 text-sm text-gray-500">{{ $subscription->plan->name }} plan</p>
        </div>
        <x-mbui.status-badge :status="$subscription->status" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <x-mbui.card>
                <h2 class="mbui-section-label">Subscription summary</h2>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2 text-sm">
                    <div>
                        <dt class="mbui-section-label">Product</dt>
                        <dd class="mt-1 font-medium text-gray-900">{{ $subscription->product->name }}</dd>
                    </div>
                    <div>
                        <dt class="mbui-section-label">Plan</dt>
                        <dd class="mt-1 text-gray-900">{{ $subscription->plan->name }}</dd>
                    </div>
                    <div>
                        <dt class="mbui-section-label">Start date</dt>
                        <dd class="mt-1 text-gray-900">{{ $subscription->start_date->format('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="mbui-section-label">Expiry date</dt>
                        <dd class="mt-1 text-gray-900">{{ $subscription->expiry_date->format('d M Y') }}</dd>
                    </div>
                    <div>
                        <dt class="mbui-section-label">Days remaining</dt>
                        <dd class="mt-1 font-bold {{ max($subscription->daysRemaining(), 0) <= 3 ? 'text-red-600' : 'text-gray-700' }}">{{ max($subscription->daysRemaining(), 0) }} days</dd>
                    </div>
                    <div>
                        <dt class="mbui-section-label">Payment</dt>
                        <dd class="mt-1">
                            @if ($subscription->order->payment)
                                <x-mbui.status-badge :status="$subscription->order->payment->status" />
                            @else
                                <span class="text-gray-500">Not captured</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </x-mbui.card>

            <x-mbui.card>
                <h2 class="mbui-section-label">Access</h2>
                <div class="mt-3">
                    @if ($subscription->isActive() || $subscription->status === 'expiring_soon')
                        <div class="rounded-lg bg-gray-100 border border-gray-200 px-4 py-3 text-sm text-gray-900">
                            Your access is <strong>active</strong>. Enjoy {{ $subscription->product->name }} until {{ $subscription->expiry_date->format('d M Y') }}.
                        </div>

                        @if (! $subscription->plan?->mbunie_plan_code)
                            @if ($credentials)
                                <div class="mt-4 rounded-lg border border-gray-200 p-4">
                                    <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Login details for {{ $subscription->product->name }}</p>
                                    <p class="mt-2 select-all whitespace-pre-wrap break-all rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 font-mono text-sm text-gray-900">{{ $credentials }}</p>
                                    <p class="mt-2 text-xs text-gray-500">Use these details to sign in to {{ $subscription->product->name }} directly. Do not share them with anyone outside your account.</p>
                                </div>
                            @elseif ($subscription->account?->isAwaitingSetup())
                                <div class="mt-4 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700">
                                    <p class="font-semibold text-gray-900">Payment received</p>
                                    <p class="mt-1">Your login details for {{ $subscription->product->name }} are being prepared. They will appear here and we will notify you as soon as they are ready, usually within a few hours.</p>
                                </div>
                            @elseif ($subscription->account)
                                <div class="mt-4 rounded-lg border border-gray-200 bg-gray-100 px-4 py-3 text-sm text-gray-900">
                                    Your access is active, but login details aren't available yet. Contact support if this doesn't resolve shortly.
                                </div>
                            @endif
                        @elseif ($subscription->plan?->mbunie_plan_code)
                            <div class="mt-4 rounded-lg border border-indigo-200 bg-indigo-50 px-4 py-4 text-sm text-gray-900">
                                <p class="font-semibold">Open Mbunie AI</p>
                                <p class="mt-1 text-gray-700">Your {{ $subscription->plan->name }} plan is active until {{ $subscription->expiry_date->format('d M Y') }}. Sign in with your MbunieHub account and use the models included in this plan.</p>
                                <a href="{{ \App\Services\MbunieAiSync::launchUrl() }}" class="mt-3 inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Open Mbunie AI</a>
                            </div>
                        @endif
                    @else
                        <div class="rounded-lg bg-gray-50 border border-gray-200 px-4 py-3 text-sm text-gray-600">
                            Access is currently <strong>{{ str_replace('_', ' ', $subscription->status) }}</strong>.
                            @if ($subscription->isExpired())
                                <a href="{{ $subscription->order?->canBeRenewed() ? route('user.orders.show', $subscription->order).'#renew' : route('public.products.show', $subscription->product) }}" class="mbui-anchor">Renew now</a>.
                            @endif
                        </div>
                    @endif
                </div>
            </x-mbui.card>
        </div>

        <div class="space-y-6">
            <div class="mbui-card p-6">
                <h2 class="mbui-section-label">Renewal</h2>
                @php $canRenew = (bool) $subscription->order?->canBeRenewed(); @endphp
                <p class="mt-2 text-sm text-gray-600">
                    @if ($canRenew)
                        Renew to extend your access to {{ $subscription->product->name }}. The new time is added after {{ $subscription->expiry_date->format('d M Y') }}.
                    @elseif ($subscription->status === 'active' || $subscription->status === 'expiring_soon')
                        You can renew from {{ \App\Models\Order::RENEW_WINDOW_DAYS }} days before {{ $subscription->expiry_date->format('d M Y') }}.
                    @else
                        This subscription is {{ str_replace('_', ' ', $subscription->status) }}. You can start a new subscription for the product.
                    @endif
                </p>
                @if ($canRenew)
                    <a href="{{ route('user.orders.show', $subscription->order) }}#renew" class="mt-4 inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                        Renew subscription
                    </a>
                @elseif (! in_array($subscription->status, ['active', 'expiring_soon'], true))
                    <a href="{{ route('public.products.show', $subscription->product) }}" class="mt-4 inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">
                        Order again
                    </a>
                @endif
            </div>

            <div class="mbui-card p-6">
                <h2 class="mbui-section-label">Related order</h2>
                <div class="mt-3 flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-gray-900">{{ $subscription->order->order_number }}</p>
                        <p class="text-xs text-gray-500">TZS {{ number_format($subscription->order->amount) }}</p>
                        <x-currency-conversion :amount="$subscription->order->amount" class="mt-1 text-xs font-semibold text-gray-600" />
                    </div>
                    <a href="{{ route('user.orders.show', $subscription->order) }}" class="mbui-anchor text-sm">View</a>
                </div>
            </div>
        </div>
    </div>

</x-layouts.user>