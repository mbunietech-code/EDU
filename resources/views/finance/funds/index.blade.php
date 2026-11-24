<x-fin.layout title="Product funds" module="funds">
    <x-fin.page-head title="Product funds" subtitle="Each product sets aside a share of every sale. Its own purchases are paid from that fund first; anything the fund cannot cover is what you top up from capital." />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
        <x-fin.kpi label="Sales" :value="fin_money($overview['totals']['revenue'])" hint="Invoices with a product" />
        <x-fin.kpi label="Set aside in funds" :value="fin_money($overview['totals']['set_aside'])" hint="By each product's percentage" />
        <x-fin.kpi label="Product purchases" :value="fin_money($overview['totals']['costs'])" :hint="'General company costs not counted: '.fin_short($overview['general_costs'])" />
        <x-fin.kpi label="Capital to top up" :value="fin_money($overview['totals']['topup'])" hint="Where a fund is overspent" :tone="$overview['totals']['topup'] > 0 ? 'warn' : 'good'" />
    </div>

    <form method="GET" class="fin-filter mb-4 mt-6 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4">
        <div><label class="mb-1 block text-xs font-medium text-gray-500">From</label><input type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm"></div>
        <div><label class="mb-1 block text-xs font-medium text-gray-500">To</label><input type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm"></div>
        <x-fin.btn type="submit" variant="secondary">Show</x-fin.btn>
    </form>

    <x-fin.card title="Funds and profit by product" flush>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left">Product</th>
                        <th class="px-4 py-2 text-right">Sales</th>
                        <th class="px-4 py-2 text-right">Revenue</th>
                        <th class="px-4 py-2 text-right">Percent</th>
                        <th class="px-4 py-2 text-right">Set aside</th>
                        <th class="px-4 py-2 text-right">Purchases</th>
                        <th class="px-4 py-2 text-right">Fund left</th>
                        <th class="px-4 py-2 text-right">Top up</th>
                        <th class="px-4 py-2 text-right">Profit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                @forelse ($overview['rows'] as $r)
                    <tr>
                        <td class="px-4 py-2 font-medium text-gray-900">{{ $r['name'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $r['sales'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($r['revenue']) }}</td>
                        <td class="px-4 py-2 text-right">
                            @if (fin_can('finance.settings.manage'))
                                <form method="POST" action="{{ route('fin.funds.update') }}" class="inline-flex items-center justify-end gap-1">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $r['id'] }}">
                                    <input type="number" name="percent" value="{{ $r['percent'] + 0 }}" min="0" max="100" step="0.01" class="w-20 rounded-lg border-gray-300 py-1 text-right text-sm" aria-label="Percent for {{ $r['name'] }}">
                                    <span class="text-gray-500">%</span>
                                    <button class="rounded-lg border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50">Save</button>
                                </form>
                            @else
                                {{ $r['percent'] + 0 }}%
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($r['set_aside']) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($r['costs']) }}<span class="text-xs text-gray-400"> ({{ $r['purchases'] }})</span></td>
                        <td class="px-4 py-2 text-right tabular-nums {{ $r['fund'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ fin_amount($r['fund']) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums {{ $r['topup'] > 0 ? 'font-semibold text-amber-700' : 'text-gray-400' }}">{{ $r['topup'] > 0 ? fin_amount($r['topup']) : '·' }}</td>
                        <td class="px-4 py-2 text-right tabular-nums {{ $r['profit'] < 0 ? 'text-red-700' : '' }}">{{ fin_amount($r['profit']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-4 py-6 text-center text-gray-400">No product sales or purchases yet.</td></tr>
                @endforelse
                </tbody>
                @if ($overview['rows'])
                <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold">
                    <tr>
                        <td class="px-4 py-2">Total</td><td></td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($overview['totals']['revenue']) }}</td><td></td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($overview['totals']['set_aside']) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($overview['totals']['costs']) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($overview['totals']['fund']) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($overview['totals']['topup']) }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ fin_amount($overview['totals']['profit']) }}</td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
    </x-fin.card>

    @if (fin_can('finance.settings.manage'))
        <x-fin.card title="Set a percentage for another product" class="mt-6">
            <form method="POST" action="{{ route('fin.funds.update') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-500">Product</label>
                    <select name="product_id" class="rounded-lg border-gray-300 text-sm" required>
                        @foreach ($products as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-500">Percent of each sale</label>
                    <input type="number" name="percent" min="0" max="100" step="0.01" required class="w-28 rounded-lg border-gray-300 text-sm">
                </div>
                <x-fin.btn type="submit">Save</x-fin.btn>
            </form>
        </x-fin.card>
    @endif

    <p class="mt-4 text-xs text-gray-500">The fund is calculated, not a separate bank balance: it is the share of that product's sales minus the purchases tied to it (set the product on an asset in Assets, or on an account in Plans). Changing a percentage re-states the whole period. Profit is sales minus those same purchases; general costs such as the server or WiFi are not charged to any product.</p>
</x-fin.layout>
