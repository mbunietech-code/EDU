<x-fin.layout title="Profit & loss" module="pnl">
    <x-fin.page-head no="09" title="Profit & loss" subtitle="Revenue less cost of sales and operating expenses. Calculated from the ledger, never typed.">
        @if (fin_can('finance.reports.export'))
            <x-fin.btn variant="secondary" icon="download" :href="route('fin.pnl.export', request()->query())">Export CSV</x-fin.btn>
            <x-fin.btn variant="secondary" icon="printer" :href="route('fin.reports.export', ['profit-loss', 'pdf', 'from' => $from, 'to' => $to])">PDF</x-fin.btn>
        @endif
    </x-fin.page-head>

    <form method="GET" class="fin-filter mb-6 rounded-xl border border-gray-200 bg-white p-4" x-data="{ preset: @js($preset) }">
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-500">Period</label>
            <select name="preset" x-model="preset" class="rounded-lg border-gray-300 text-sm">
                <option value="this_month">This month</option><option value="last_month">Last month</option><option value="this_quarter">This quarter</option><option value="this_year">This year</option><option value="custom">Custom</option>
            </select>
        </div>
        <template x-if="preset === 'custom'">
            <div class="flex gap-2">
                <div><label class="mb-1 block text-xs font-medium text-gray-500">From</label><input type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm"></div>
                <div><label class="mb-1 block text-xs font-medium text-gray-500">To</label><input type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm"></div>
            </div>
        </template>
        <div>
            <label class="mb-1 block text-xs font-medium text-gray-500">Cost centre</label>
            <select name="department" class="rounded-lg border-gray-300 text-sm">
                <option value="">Whole company</option>
                @foreach ($departments as $id => $n)<option value="{{ $id }}" @selected((string) request('department') === (string) $id)>{{ $n }}</option>@endforeach
            </select>
        </div>
        <x-fin.btn variant="secondary" icon="filter">Apply</x-fin.btn>
        <p class="text-xs text-gray-500 sm:ml-auto">{{ fin_date($from) }} – {{ fin_date($to) }}, compared with {{ fin_date($prevFrom) }} – {{ fin_date($prevTo) }}</p>
    </form>

    @php
        $delta = fn ($now, $before) => $before != 0 ? round(($now - $before) / abs($before) * 100, 1) : null;
    @endphp
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Revenue" :value="fin_money($pnl['revenue'])" :hint="($d = $delta($pnl['revenue'], $prev['revenue'])) !== null ? ($d >= 0 ? '+' : '').$d.'% vs previous period' : 'No previous-period revenue'" />
        <x-fin.kpi label="Gross profit" :value="fin_money($pnl['gross_profit'])" :hint="$pnl['gross_margin'] !== null ? $pnl['gross_margin'].'% gross margin' : '—'" />
        <x-fin.kpi label="Net profit" :value="fin_money($pnl['net_profit'])" :tone="$pnl['net_profit'] < 0 ? 'bad' : 'good'" :hint="$pnl['net_margin'] !== null ? $pnl['net_margin'].'% net margin' : '—'" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-fin.card title="P&L statement" class="xl:col-span-2" flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Account</th><th class="num">This period</th><th class="num">Previous</th><th class="num">Change</th></tr></thead>
                    <tbody>
                    @php $prevAmounts = collect($prev['sections'])->flatten(1)->mapWithKeys(fn ($r) => [$r['account']->id => $r['amount']]); @endphp
                    @foreach (['revenue' => 'Revenue', 'cost_of_sales' => 'Cost of sales', 'expenses' => 'Operating expenses'] as $key => $label)
                        <tr class="bg-gray-50"><td colspan="4" class="!py-2 text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $label }}</td></tr>
                        @forelse ($pnl['sections'][$key] as $r)
                            @php $p = $prevAmounts[$r['account']->id] ?? 0; @endphp
                            <tr>
                                <td class="pl-8"><a class="fin-link" href="{{ route('fin.ledger.accounts.show', ['account' => $r['account']->id, 'from' => $from, 'to' => $to]) }}">{{ $r['account']->label() }}</a></td>
                                <td class="num">{{ fin_amount($r['amount']) }}</td>
                                <td class="num text-gray-500">{{ fin_amount($p) }}</td>
                                <td class="num text-xs {{ $r['amount'] - $p > 0 ? ($key === 'revenue' ? 'text-emerald-700' : 'text-red-700') : 'text-gray-500' }}">{{ ($r['amount'] - $p) >= 0 ? '+' : '' }}{{ fin_short($r['amount'] - $p) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="pl-8 text-gray-400">Nothing posted</td></tr>
                        @endforelse
                        @if ($key === 'cost_of_sales')
                            <tr class="font-semibold"><td>Gross profit</td><td class="num">{{ fin_amount($pnl['gross_profit']) }}</td><td class="num text-gray-500">{{ fin_amount($prev['gross_profit']) }}</td><td></td></tr>
                        @endif
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr><td>Net profit</td><td class="num {{ $pnl['net_profit'] < 0 ? 'text-red-700' : '' }}">{{ fin_money($pnl['net_profit']) }}</td><td class="num text-gray-500">{{ fin_amount($prev['net_profit']) }}</td><td></td></tr>
                    </tfoot>
                </table>
            </div>
        </x-fin.card>
        <div class="space-y-6">
            <x-fin.card title="Cost breakdown" subtitle="Cost of sales and operating expenses">
                @php $costs = collect($pnl['sections']['cost_of_sales'])->merge($pnl['sections']['expenses'])->filter(fn ($r) => $r['amount'] > 0)->sortByDesc('amount')->take(7); @endphp
                <x-fin.chart type="doughnut" height="h-56" :labels="$costs->map(fn ($r) => $r['account']->name)->values()->all()" :datasets="[['label' => 'Cost', 'data' => $costs->pluck('amount')->values()->all()]]" />
            </x-fin.card>
            <x-fin.card title="Margin trend" subtitle="Net margin %, last 6 months">
                <x-fin.chart type="line" height="h-48" :money="false" :labels="array_column($trend, 'label')" :datasets="[['label' => 'Net margin %', 'data' => $margins, 'color' => '#10b981']]" />
            </x-fin.card>
        </div>
    </div>
</x-fin.layout>
