<x-fin.layout title="Petty cash" module="petty-cash">
    <x-fin.page-head no="08a" title="Petty cash"
        subtitle="The office float for small daily costs. Each month carries what is left, adds a top-up and lists the spending.">
        <form method="GET" class="flex items-end gap-2">
            <div>
                <label for="month" class="mb-1 block text-xs font-medium text-gray-500">Month</label>
                <select id="month" name="month" class="rounded-lg border-gray-300 text-sm" onchange="this.form.submit()">
                    @foreach ($months as $value => $label)
                        <option value="{{ $value }}" @selected($value === $selectedMonth)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><x-fin.btn type="submit" variant="secondary" size="sm">Show</x-fin.btn></noscript>
        </form>
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-fin.kpi label="Carried in" :value="fin_money($carried)" hint="What was left from last month" />
        <x-fin.kpi label="Top-up" :value="$period ? fin_money($period->top_up_amount) : 'Not started'"
            :hint="$period ? 'Source: '.($sources[$period->source] ?? $period->source) : 'Set the target and top-up below'" />
        <x-fin.kpi label="Spent" :value="fin_money($spent)" :hint="$items->count().' item'.($items->count() === 1 ? '' : 's')" />
        <x-fin.kpi label="Remaining" :value="fin_money($remaining)" :hint="'Float '.fin_short($float).' · target '.fin_short($target)"
            :tone="$remaining < 0 ? 'bad' : 'default'" />
    </div>

    @if ($remaining < 0)
        <div class="mt-4 rounded-xl border border-red-200 bg-red-50 px-5 py-3 text-sm text-red-700">
            Petty cash is overspent by {{ fin_money(-$remaining) }}. Increase the top-up or record where the extra money came from.
        </div>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-fin.card title="{{ $period ? 'Float for '.$month_label : 'Start '.$month_label }}"
            subtitle="Carried in plus the top-up is the money available this month." class="xl:col-span-1">
            <form method="POST" action="{{ route('fin.petty-cash.month') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <x-fin.field label="Target float" name="target_amount" type="number" :value="(float) ($period?->target_amount ?? $target)" required />
                <x-fin.field label="Top-up this month" name="top_up_amount" type="number" :value="(float) ($period?->top_up_amount ?? $suggested_top_up)" required
                    :hint="'Suggested '.fin_money($suggested_top_up).' to bring the float back to '.fin_money($target)" />
                <x-fin.field label="Top-up source" name="source" :options="$sources" :value="$period?->source ?? 'profit'" required />
                <x-fin.field label="Notes" name="notes" type="textarea" :value="$period?->notes" />
                <div class="flex justify-end">
                    <x-fin.btn type="submit" icon="check">{{ $period ? 'Save month' : 'Start month' }}</x-fin.btn>
                </div>
            </form>
        </x-fin.card>

        <x-fin.card title="Spending in {{ $month_label }}" subtitle="Small daily costs paid from the float." class="xl:col-span-2" flush>
            @if (! $period)
                <x-fin.empty title="This month has not started" icon="wallet">
                    Set the target and top-up on the left, then add the month's spending.
                </x-fin.empty>
            @else
                <form method="POST" action="{{ route('fin.petty-cash.items.store') }}"
                    class="grid grid-cols-1 gap-3 border-b border-gray-100 p-5 sm:grid-cols-5 sm:items-end">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <div class="sm:col-span-1">
                        <x-fin.field label="Date" name="spent_at" type="date" :value="$defaultItemDate" required />
                    </div>
                    <div class="sm:col-span-1">
                        <x-fin.field label="Category" name="category" :options="array_combine($categories, $categories)" blank="Choose..." required />
                    </div>
                    <div class="sm:col-span-1">
                        <x-fin.field label="Description" name="description" maxlength="255" placeholder="e.g. Luku ya ofisi" />
                    </div>
                    <div class="sm:col-span-1">
                        <x-fin.field label="Amount" name="amount" type="number" step="0.01" required />
                    </div>
                    <div class="sm:col-span-1">
                        <x-fin.btn type="submit" icon="plus">Add</x-fin.btn>
                    </div>
                </form>

                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Category</th>
                                <th>Description</th>
                                <th class="num">Amount</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td>{{ fin_date($item->spent_at) }}</td>
                                <td class="font-medium text-gray-900">{{ $item->category }}</td>
                                <td class="max-w-xs truncate">{{ $item->description ?? '-' }}</td>
                                <td class="num">{{ fin_amount($item->amount) }}</td>
                                <td class="text-right">
                                    @if (fin_can('finance.prepare'))
                                        <form method="POST" action="{{ route('fin.petty-cash.items.destroy', $item) }}"
                                            onsubmit="return confirm('Remove this spending?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="text-xs font-medium text-red-700 hover:underline">Remove</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-gray-400">No spending recorded this month.</td>
                            </tr>
                        @endforelse
                        </tbody>
                        @if ($items->isNotEmpty())
                            <tfoot class="border-t border-gray-200 bg-gray-50 font-semibold">
                                <tr>
                                    <td class="px-4 py-2" colspan="3">Total spent</td>
                                    <td class="num">{{ fin_amount($spent) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            @endif
        </x-fin.card>
    </div>

    <x-fin.card title="How the float moves" class="mt-6">
        <div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">1. Carry</p>
                <p class="mt-1 text-gray-600">What was left last month becomes this month's opening balance.</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">2. Top up</p>
                <p class="mt-1 text-gray-600">Add money from profit or capital to bring the float back to the target.</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">3. Spend</p>
                <p class="mt-1 text-gray-600">Record luku, bando, transport and other small costs as they happen.</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">4. Balance</p>
                <p class="mt-1 text-gray-600">Carried + top-up - spent. A negative balance means the float was overspent.</p>
            </div>
        </div>
        <p class="mt-4 text-xs text-gray-500">
            This page tracks the float. Amounts not yet recorded in Expenses are subtracted from the profit pool on the
            <a class="fin-link" href="{{ route('fin.model.index') }}">Business Model</a> page, so profit is not overstated.
        </p>
    </x-fin.card>
</x-fin.layout>
