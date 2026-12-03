<x-fin.layout title="Business model" module="model">
    <x-fin.page-head no="02b" title="Business model"
        subtitle="Sale price less the wholesale cost returns capital. Only the gross profit goes into the pool, and expenses come off the pool.">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500" for="from">From</label>
                <input id="from" type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-gray-500" for="to">To</label>
                <input id="to" type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm">
            </div>
            <x-fin.btn type="submit" variant="secondary" icon="filter">Show</x-fin.btn>
        </form>
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-fin.kpi label="Sales" :value="fin_money($totals['revenue'])" :hint="fin_amount($totals['units']).' subscriptions sold'" />
        <x-fin.kpi label="Cost returned to capital" :value="fin_money($totals['cost'])" hint="Capital stays constant" />
        <x-fin.kpi label="Profit pool" :value="fin_money($totals['pool'])" :hint="$totals['margin'] !== null ? $totals['margin'].'% gross margin' : 'No sales in this period'"
            :tone="$totals['pool'] < 0 ? 'bad' : 'default'" />
        <x-fin.kpi label="Net profit" :value="fin_money($totals['net_profit'])"
            :hint="'Pool less expenses '.fin_short($totals['operating_expenses'] + $totals['unassigned_cost'] + $totals['petty_cash'] + $totals['payroll'])"
            :tone="$totals['net_profit'] < 0 ? 'bad' : 'good'" />
    </div>

    @if ($missing_cost)
        <div class="mt-4 rounded-xl border border-gray-200 bg-white px-5 py-3 text-sm text-gray-600">
            {{ $missing_cost }} product{{ $missing_cost === 1 ? '' : 's' }} still use recorded purchases as the cost because no wholesale cost is set.
            Set the unit cost at the bottom of this page for a consistent profit pool.
        </div>
    @endif

    <x-fin.card title="Product by product" subtitle="Cost is the wholesale price times the subscriptions sold; recorded purchases are used when no unit cost is set."
        class="mt-6" flush>
        <div class="fin-scroll">
            <table class="fin-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="num">Sold</th>
                        <th class="num">Sales</th>
                        <th class="num">Unit cost</th>
                        <th class="num">Cost to capital</th>
                        <th class="num">Gross profit</th>
                        <th class="num">Margin</th>
                        <th>Pool</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td class="font-medium text-gray-900">
                            {{ $r['name'] }}
                            @if ($r['status'] === 'unassigned')
                                <span class="ml-1 text-xs font-normal text-gray-400">no product</span>
                            @endif
                        </td>
                        <td class="num">{{ fin_amount($r['units']) }}</td>
                        <td class="num">{{ fin_amount($r['revenue']) }}</td>
                        <td class="num">
                            {{ $r['unit_cost'] > 0 ? fin_amount($r['unit_cost']) : '-' }}
                            @if ($r['cost_source'] === 'purchases')
                                <span class="block text-[11px] text-gray-400">from purchases</span>
                            @endif
                        </td>
                        <td class="num">{{ fin_amount($r['cost']) }}</td>
                        <td class="num {{ $r['gross'] < 0 ? 'text-red-700' : '' }}">{{ fin_amount($r['gross']) }}</td>
                        <td class="num">{{ $r['margin'] !== null ? $r['margin'].'%' : '-' }}</td>
                        <td>
                            @if ($r['status'] === 'loss')
                                <span class="text-xs font-medium text-red-700">Loss covered by pool</span>
                            @elseif ($r['status'] === 'profit')
                                <span class="text-xs text-gray-600">Adds to pool</span>
                            @elseif ($r['status'] === 'unassigned')
                                <span class="text-xs text-gray-600">Assign a product</span>
                            @else
                                <span class="text-xs text-gray-400">Break-even</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-6 text-center text-gray-400">
                            No product sales or costs in this period.
                        </td>
                    </tr>
                @endforelse
                </tbody>
                @if ($rows)
                    <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold">
                        <tr>
                            <td class="px-4 py-2">Total</td>
                            <td class="num">{{ fin_amount($totals['units']) }}</td>
                            <td class="num">{{ fin_amount($totals['revenue']) }}</td>
                            <td></td>
                            <td class="num">{{ fin_amount($totals['cost']) }}</td>
                            <td class="num {{ $totals['gross'] < 0 ? 'text-red-700' : '' }}">{{ fin_amount($totals['gross']) }}</td>
                            <td class="num">{{ $totals['margin'] !== null ? $totals['margin'].'%' : '-' }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </x-fin.card>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-fin.card title="How the pool is used" subtitle="Gross profit first, then the month's expenses" class="xl:col-span-2">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <dt class="text-gray-500">Gross profit from every product</dt>
                    <dd class="tabular-nums font-medium">{{ fin_money($totals['pool']) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-gray-500">Losses covered from the pool</dt>
                    <dd class="tabular-nums">-{{ fin_amount($totals['loss_covered']) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-gray-500">Operating expenses (petty cash, payroll and other)</dt>
                    <dd class="tabular-nums">-{{ fin_amount($totals['operating_expenses']) }}</dd>
                </div>
                @if ($totals['unassigned_cost'] > 0)
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Product costs without a product (assign them)</dt>
                        <dd class="tabular-nums">-{{ fin_amount($totals['unassigned_cost']) }}</dd>
                    </div>
                @endif
                @if ($totals['petty_cash'] > 0)
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Petty cash recorded but not yet in expenses</dt>
                        <dd class="tabular-nums">-{{ fin_amount($totals['petty_cash']) }}</dd>
                    </div>
                @endif
                @if ($totals['payroll'] > 0)
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Payroll approved or paid</dt>
                        <dd class="tabular-nums">-{{ fin_amount($totals['payroll']) }}</dd>
                    </div>
                @endif
                <div class="flex justify-between border-t border-gray-100 pt-3 text-base font-semibold">
                    <dt>Net profit</dt>
                    <dd class="tabular-nums {{ $totals['net_profit'] < 0 ? 'text-red-700' : '' }}">{{ fin_money($totals['net_profit']) }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-xs text-gray-500">
                The cost of every sale is returned to capital before profit is counted. When a product sells below cost,
                the shortfall is taken from the pool so capital stays at the same level. Set the wholesale cost to the
                true supplier price to keep capital exactly where it was; a higher amount adds a buffer. Product accounts
                and purchases linked to company assets are treated as capital, not operating expenses; only costs such as
                rent, utilities, internet, petty cash and salaries are deducted. Recorded product purchases
                ({{ fin_money($totals['recorded_purchases']) }} in this period) are shown for reconciliation; when a unit cost
                is set they are not counted twice.
            </p>
        </x-fin.card>

        <x-fin.card title="Capital position" subtitle="Owner money plus director credit">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <dt class="text-gray-500">Owner's capital</dt>
                    <dd class="tabular-nums">{{ fin_money($capital['owner_capital']) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-gray-500">Credit from directors / loans</dt>
                    <dd class="tabular-nums">{{ fin_money($capital['credit']) }}</dd>
                </div>
                <div class="flex justify-between border-t border-gray-100 pt-3 font-semibold">
                    <dt>Total capital</dt>
                    <dd class="tabular-nums">{{ fin_money($capital['total']) }}</dd>
                </div>
                <div class="flex justify-between pt-1 text-xs text-gray-500">
                    <dt>Loans repaid so far</dt>
                    <dd class="tabular-nums">{{ fin_amount($capital['loans_repaid']) }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-xs text-gray-500">
                Director money is a loan (credit), not owner capital. It is repaid before profit is shared.
            </p>
            <a href="{{ route('fin.capital.index') }}" class="fin-link mt-3 inline-block text-xs">Open capital ledger</a>
        </x-fin.card>
    </div>

    @if (fin_can('finance.settings.manage'))
        <x-fin.card title="Wholesale cost per product" subtitle="What one subscription costs us. Example: sale 10,000 with cost 8,000 returns 8,000 to capital and leaves 2,000 profit."
            class="mt-6">
            <form method="POST" action="{{ route('fin.model.costs') }}">
                @csrf
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th class="num">Selling price</th>
                                <th class="num">Wholesale cost</th>
                                <th class="num">Gross per sale</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach ($products as $product)
                            <tr>
                                <td class="font-medium text-gray-900">{{ $product->name }}</td>
                                <td class="num">{{ fin_amount($product->price) }}</td>
                                <td class="num">
                                    <input type="number" name="costs[{{ $product->id }}]" value="{{ (float) $product->cost_price }}"
                                        min="0" step="0.01" class="w-32 rounded-lg border-gray-300 py-1 text-right text-sm"
                                        aria-label="Wholesale cost for {{ $product->name }}">
                                </td>
                                <td class="num">{{ fin_amount((float) $product->price - (float) $product->cost_price) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex justify-end">
                    <x-fin.btn type="submit" icon="check">Save costs</x-fin.btn>
                </div>
            </form>
        </x-fin.card>
    @endif
</x-fin.layout>
