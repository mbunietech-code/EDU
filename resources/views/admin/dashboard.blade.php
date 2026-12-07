<x-layouts.admin title="Dashboard" header="Dashboard">

    <style>
        .rev-mask, .rev-eye-off { display: none; }
        html[data-hide-revenue="true"] .rev-real, html[data-hide-revenue="true"] .rev-eye { display: none; }
        html[data-hide-revenue="true"] .rev-mask, html[data-hide-revenue="true"] .rev-eye-off { display: block; }
    </style>
    <script>
        // Hidden unless this browser has explicitly chosen to show it.
        document.documentElement.dataset.hideRevenue = 'true';
        try { if (localStorage.getItem('admin.hideRevenue') === '0') document.documentElement.dataset.hideRevenue = 'false'; } catch (e) {}
        function toggleRevenueMask() {
            const hide = document.documentElement.dataset.hideRevenue !== 'true';
            document.documentElement.dataset.hideRevenue = hide ? 'true' : 'false';
            try { localStorage.setItem('admin.hideRevenue', hide ? '1' : '0'); } catch (e) {}
        }
    </script>

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Operations Overview</h1>
            <p class="mt-1 text-sm text-gray-500">Real-time health of the MbunieEduHub access platform.</p>
        </div>
    </div>

    {{-- What is waiting for this person on the team (only what their permissions allow). --}}
    @php $waiting = \App\Support\AdminAttention::items(auth()->user()); @endphp
    <section class="mt-6" aria-labelledby="attention-title">
        <h2 id="attention-title" class="mbui-section-label">Needs your attention</h2>
        @if (count($waiting))
            <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($waiting as $w)
                    <a href="{{ route($w['route']) }}" class="mbui-card group flex items-start gap-3 p-4 transition hover:border-indigo-300 hover:shadow-md">
                        <span class="flex h-10 min-w-10 items-center justify-center rounded-lg bg-indigo-50 px-2 text-lg font-bold text-indigo-700">{{ $w['count'] > 99 ? '99+' : $w['count'] }}</span>
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-gray-900">{{ $w['label'] }}</span>
                            <span class="block text-xs text-gray-500">{{ $w['hint'] }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="mbui-card mt-3 flex items-center gap-3 border-green-200 bg-green-50 p-4 text-sm text-green-800">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                Nothing is waiting. Payments, messages, research and feedback are all up to date.
            </div>
        @endif
    </section>

    <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
        <x-mbui.stats-card title="Total Users" :value="number_format($metrics['total_users'])" />
        <x-mbui.stats-card title="Total Products" :value="number_format($metrics['total_products'])" />
        <x-mbui.stats-card title="Active Subscriptions" :value="number_format($metrics['active_subscriptions'])" />
        @if ($can['payments'])
            <x-mbui.stats-card title="Pending Payments" :value="number_format($metrics['pending_payments'])" />
        @endif
        <x-mbui.stats-card title="Accounts (Avail / Total)" :value="$metrics['available_accounts'] . ' / ' . $metrics['total_accounts']" :trend="$metrics['assigned_accounts'] . ' assigned'" />
        <x-mbui.stats-card title="Expiring Soon" :value="number_format($metrics['expiring_soon'])" :trend="'Threshold: 3 days'" />
        <x-mbui.stats-card title="Expired" :value="number_format($metrics['expired_subscriptions'])" />
        @if ($can['revenue'])
        <div class="mbui-card p-6">
            <div class="flex items-center justify-between">
                <p class="text-sm font-medium text-gray-500">Monthly Revenue</p>
                <button type="button" onclick="toggleRevenueMask()" class="rounded-lg p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700" title="Show / hide revenue" aria-label="Show or hide revenue">
                    <svg class="rev-eye h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                    <svg class="rev-eye-off h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                    </svg>
                </button>
            </div>
            <p class="rev-real mt-2 text-2xl font-bold tracking-tight text-gray-900">TZS {{ number_format($metrics['monthly_revenue']) }}</p>
            <p class="rev-real mt-1 text-xs text-gray-500">≈ ${{ number_format($metrics['monthly_revenue'] * $rates['USD'], 2) }} USD · ≈ ¥{{ number_format($metrics['monthly_revenue'] * $rates['CNY'], 2) }} CNY</p>
            <p class="rev-mask mt-2 text-2xl font-bold tracking-tight text-gray-900">TZS ••••••</p>
            <p class="rev-mask mt-1 text-xs text-gray-500">≈ $•••• USD · ≈ ¥•••• CNY</p>
        </div>
        @endif
    </div>

    {{-- Full width, one under the other: side by side each table was only half the
         page, and the "≈ $ USD · ≈ ¥ CNY" line under every amount forced a horizontal scrollbar.
         Orders, payments and revenue only for admins with those permissions. --}}
    @if ($can['orders'] || $can['payments'])
    <div class="mt-8 grid gap-8">
        @if ($can['orders'])
        <x-mbui.table :title="'Recent Orders'">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-200">
                    <th class="mbui-th">Order</th>
                    <th class="mbui-th">User</th>
                    <th class="mbui-th">Product</th>
                    <th class="mbui-th">Amount</th>
                    <th class="mbui-th">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($recentOrders as $order)
                    <tr>
                        <td class="mbui-td"><x-mbui.order-link :order="$order" :href="route('admin.orders.show', $order)" :show-date="false" /></td>
                        <td class="mbui-td">{{ $order->user->name }}</td>
                        <td class="mbui-td">{{ $order->itemName() }}</td>
                        <td class="mbui-td">TZS {{ number_format($order->amount) }}
                            <x-currency-conversion :amount="$order->amount" stacked class="mt-1 text-xs font-semibold text-gray-600" />
                        </td>
                        <td class="mbui-td"><x-mbui.status-badge :status="$order->displayStatus()" :label="$order->displayStatusLabel()" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="mbui-td text-center text-gray-400">No orders yet</td></tr>
                @endforelse
            </tbody>
        </x-mbui.table>
        @endif

        @if ($can['payments'])
        <x-mbui.table :title="'Recent Payments'">
            <thead>
                <tr class="bg-gray-50 border-b border-gray-200">
                    <th class="mbui-th">Order</th>
                    <th class="mbui-th">User</th>
                    <th class="mbui-th">Amount</th>
                    <th class="mbui-th">Status</th>
                    <th class="mbui-th">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($recentPayments as $payment)
                    <tr>
                        <td class="mbui-td"><a href="{{ route('admin.payments.show', $payment) }}" class="mbui-anchor">{{ $payment->order->order_number }}</a></td>
                        <td class="mbui-td">{{ $payment->user->name }}</td>
                        <td class="mbui-td">TZS {{ number_format($payment->amount) }}
                            <x-currency-conversion :amount="$payment->amount" stacked class="mt-1 text-xs font-semibold text-gray-600" />
                        </td>
                        <td class="mbui-td"><x-mbui.status-badge :status="$payment->status" /></td>
                        <td class="mbui-td">
                            @if ($payment->isPending())
                                <a href="{{ route('admin.payments.show', $payment) }}" class="mbui-anchor text-sm">Review</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="mbui-td text-center text-gray-400">No payments yet</td></tr>
                @endforelse
            </tbody>
        </x-mbui.table>
        @endif
    </div>
    @endif

    @if ($can['revenue'])
    <div class="mt-8">
        <x-mbui.card>
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold text-gray-900">Revenue (last 6 months)</h2>
                <a href="{{ route('admin.reports.revenue') }}" class="mbui-anchor text-sm">Full report</a>
            </div>
            <div class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($revenueReport as $row)
                    <div class="rounded-lg bg-gradient-to-br from-indigo-50 to-gray-100 p-4 text-center">
                        <p class="text-xs font-medium text-gray-500">{{ Carbon\Carbon::create($row['year'], $row['month'])->format('M Y') }}</p>
                        <div class="rev-real">
                            <p class="mt-1 text-sm font-bold text-gray-900">TZS {{ number_format((float) $row['total']) }}</p>
                            <x-currency-conversion :amount="$row['total']" class="mt-1 text-xs font-semibold text-gray-600" />
                        </div>
                        <p class="rev-mask mt-1 text-sm font-bold text-gray-900">TZS ••••••</p>
                    </div>
                @endforeach
            </div>
        </x-mbui.card>
    </div>
    @endif

</x-layouts.admin>
