<x-fin.layout title="Dashboard" module="dashboard">
    <x-fin.page-head no="01" title="Executive finance overview" subtitle="Cash position, receivables, payables, revenue, expenses and profit from the general ledger.">
        <form method="GET" class="flex flex-wrap items-center gap-2" x-data="{ range: @js($range) }">
            <select name="range" x-model="range" @change="if (range !== 'custom') $el.form.submit()" class="rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" aria-label="Date range">
                <option value="month">This month</option>
                <option value="quarter">This quarter</option>
                <option value="year">This year</option>
                <option value="custom">Custom…</option>
            </select>
            <template x-if="range === 'custom'">
                <div class="flex items-center gap-2">
                    <input type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
                    <input type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
                    <x-fin.btn variant="secondary" size="sm">Apply</x-fin.btn>
                </div>
            </template>
        </form>
        @if (fin_can('finance.reports.export'))
            <x-fin.btn variant="secondary" icon="download" :href="route('fin.dashboard.export', ['from' => $from, 'to' => $to])">Export</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-fin.kpi label="Cash balance" :value="fin_money($kpi['cash'])" hint="All bank, cash and mobile accounts" :href="fin_can('finance.view') ? route('fin.money.index') : null" />
        <x-fin.kpi label="Receivables" :value="fin_money($kpi['receivables'])" :hint="$kpi['overdue_ar_count'].' overdue · '.fin_money($kpi['overdue_ar_amount'])" :tone="$kpi['overdue_ar_count'] ? 'warn' : 'default'" :href="fin_can('finance.view') ? route('fin.receivables.index') : null" />
        <x-fin.kpi label="Payables" :value="fin_money($kpi['payables'])" hint="Approved supplier bills not yet paid" :href="fin_can('finance.view') ? route('fin.payables.index') : null" />
        <x-fin.kpi label="Ledger net (posted)" :value="fin_money($kpi['net_profit'])" :hint="'Posted entries only - business model net '.fin_short($business['totals']['net_profit'])" :tone="$kpi['net_profit'] < 0 ? 'bad' : 'good'" :href="route('fin.pnl.index', ['from' => $from, 'to' => $to])" />
    </div>

    @php $top = $topProducts->first(); @endphp
    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-fin.kpi label="Total capital" :value="fin_money($business['capital']['total'])"
            :hint="'Owner '.fin_short($business['capital']['owner_capital']).' + credit '.fin_short($business['capital']['credit'])"
            :href="route('fin.model.index')" />
        <x-fin.kpi label="Profit pool" :value="fin_money($business['totals']['pool'])"
            :hint="'Net after expenses '.fin_short($business['totals']['net_profit'])"
            :tone="$business['totals']['net_profit'] < 0 ? 'bad' : 'good'" :href="route('fin.model.index')" />
        <x-fin.kpi label="Petty cash left" :value="fin_money($pettyCash['remaining'])"
            :hint="$pettyCash['period'] ? $pettyCash['month_label'].' - target '.fin_short($pettyCash['target']) : $pettyCash['month_label'].' - not started'"
            :tone="$pettyCash['remaining'] < 0 ? 'bad' : 'default'" :href="route('fin.petty-cash.index')" />
        <x-fin.kpi label="Top product" :value="$top['name'] ?? 'No sales yet'"
            :hint="$top ? 'Gross '.fin_short($top['gross']).' - '.$top['units'].' sold' : 'Set product costs in Business model'"
            :href="route('fin.model.index')" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-fin.card title="Cash flow & revenue trend" subtitle="Last 6 months, posted entries only" class="xl:col-span-2">
            <x-fin.chart type="bar" height="h-72" :labels="array_column($trend, 'label')" :datasets="[
                ['label' => 'Revenue', 'data' => array_column($trend, 'revenue'), 'color' => '#4f46e5'],
                ['label' => 'Expenses', 'data' => array_column($trend, 'expenses'), 'color' => '#94a3b8'],
                ['label' => 'Closing cash', 'data' => array_column($trend, 'cash'), 'type' => 'line', 'color' => '#4b5563'],
            ]" />
        </x-fin.card>

        <x-fin.card title="Pending approvals" subtitle="Purchase requests, bills, payroll batches and exceptions" flush>
            <x-slot:actions><a href="{{ route('fin.approvals.index') }}" class="fin-link text-xs">Open queue</a></x-slot:actions>
            @forelse ($approvals as $a)
                <a href="{{ route('fin.approvals.show', $a) }}" class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50">
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-gray-900">{{ $a->title }}</p>
                        <p class="text-xs text-gray-500">{{ $a->typeLabel() }} · {{ $a->requester?->name }} · {{ $a->requested_at?->diffForHumans() }}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm font-semibold tabular-nums text-gray-900">{{ fin_short($a->amount) }}</p>
                        @if ($a->isOverdue())<x-fin.badge status="overdue" label="Overdue" />@endif
                    </div>
                </a>
            @empty
                <x-fin.empty title="No approvals waiting" icon="check">Everything submitted has been decided.</x-fin.empty>
            @endforelse
        </x-fin.card>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-fin.card title="Overdue invoices" subtitle="Customers past their due date" flush>
            <x-slot:actions><a href="{{ route('fin.receivables.index', ['filter' => 'overdue']) }}" class="fin-link text-xs">All debtors</a></x-slot:actions>
            @if ($overdue->isEmpty())
                <x-fin.empty title="No overdue invoices" icon="document" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Invoice</th><th>Customer</th><th class="num">Days late</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($overdue as $i)
                            <tr>
                                <td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $i) }}">{{ $i->number }}</a></td>
                                <td class="max-w-[12rem] truncate">{{ $i->customer?->name }}</td>
                                <td class="num text-red-700">{{ $i->daysOverdue() }}</td>
                                <td class="num font-medium">{{ fin_amount($i->balance()) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>

        <x-fin.card title="Bills due in the next 14 days" subtitle="Approved supplier bills to schedule" flush>
            <x-slot:actions><a href="{{ route('fin.payables.index') }}" class="fin-link text-xs">All creditors</a></x-slot:actions>
            @if ($billsDue->isEmpty())
                <x-fin.empty title="Nothing due soon" icon="truck" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Bill</th><th>Supplier</th><th>Due</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($billsDue as $b)
                            <tr>
                                <td><a class="fin-link" href="{{ route('fin.payables.bills.show', $b) }}">{{ $b->number }}</a></td>
                                <td class="max-w-[12rem] truncate">{{ $b->supplier?->name }}</td>
                                <td class="{{ $b->isOverdue() ? 'text-red-700' : '' }}">{{ fin_date($b->due_date) }}</td>
                                <td class="num font-medium">{{ fin_amount($b->balance()) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
        @foreach ([['Revenue', $pnl['revenue']], ['Cost of sales', $pnl['cost_of_sales']], ['Gross profit', $pnl['gross_profit']], ['Operating costs', $pnl['expenses']], ['Net profit', $pnl['net_profit']], ['Pending approvals', $kpi['pending_approvals']]] as [$l, $v])
            <div class="rounded-lg border border-gray-200 bg-white px-4 py-3">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">{{ $l }}</p>
                <p class="mt-1 text-sm font-semibold tabular-nums text-gray-900">{{ $l === 'Pending approvals' ? $v : fin_short($v) }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-fin.card title="Profit by product" subtitle="Cost returns to capital; only the gross profit goes into the pool." class="xl:col-span-2" flush>
            @if ($topProducts->isEmpty())
                <x-fin.empty title="No product sales in this period" icon="chart">
                    Record invoices with products, then set the wholesale cost in Business model.
                </x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="num">Sold</th>
                                <th class="num">Sales</th>
                                <th class="num">Cost to capital</th>
                                <th class="num">Gross profit</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($topProducts as $row)
                            <tr>
                                <td class="font-medium text-gray-900">{{ $row['name'] }}</td>
                                <td class="num">{{ fin_amount($row['units']) }}</td>
                                <td class="num">{{ fin_amount($row['revenue']) }}</td>
                                <td class="num">{{ fin_amount($row['cost']) }}</td>
                                <td class="num {{ $row['gross'] < 0 ? 'text-red-700' : '' }}">{{ fin_amount($row['gross']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">
                    <a href="{{ route('fin.model.index', ['from' => $from, 'to' => $to]) }}" class="fin-link text-xs">Open the full business model</a>
                </div>
            @endif
        </x-fin.card>

        <x-fin.card title="Petty cash - {{ $pettyCash['month_label'] }}" subtitle="Carried in plus top-up, less spending">
            @if (! $pettyCash['period'])
                <p class="mb-3 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">This month has not started yet. Set the target and top-up on the petty cash page.</p>
            @endif
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between"><dt class="text-gray-500">Carried in</dt><dd class="tabular-nums">{{ fin_money($pettyCash['carried']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-500">Top-up{{ $pettyCash['period'] ? '' : ' (suggested)' }}</dt><dd class="tabular-nums">{{ fin_money($pettyCash['period']?->top_up_amount ?? $pettyCash['suggested_top_up']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-500">Spent</dt><dd class="tabular-nums">-{{ fin_amount($pettyCash['spent']) }}</dd></div>
                <div class="flex justify-between border-t border-gray-100 pt-3 font-semibold">
                    <dt>Remaining</dt>
                    <dd class="tabular-nums {{ $pettyCash['remaining'] < 0 ? 'text-red-700' : '' }}">{{ fin_money($pettyCash['remaining']) }}</dd>
                </div>
            </dl>
            <a href="{{ route('fin.petty-cash.index') }}" class="fin-link mt-3 inline-block text-xs">Open petty cash</a>
        </x-fin.card>
    </div>
</x-fin.layout>
