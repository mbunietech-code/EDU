<x-fin.layout :title="$po->number" module="purchases" :crumbs="['Orders' => route('fin.purchases.index', ['tab' => 'orders']), $po->number => null]">
    <x-fin.page-head :title="'Purchase order '.$po->number" :subtitle="$po->supplier->name">
        <x-fin.badge :status="$po->status" />
        @if (fin_can('finance.prepare'))
            @if (in_array($po->status, ['draft', 'returned']))
                <x-fin.btn variant="secondary" icon="pencil" :href="route('fin.purchases.orders.edit', $po)">Edit</x-fin.btn>
                <form method="POST" action="{{ route('fin.purchases.orders.submit', $po) }}">@csrf<x-fin.btn icon="send">Send for approval</x-fin.btn></form>
            @endif
            @if (in_array($po->status, ['received', 'partially_received']))
                <form method="POST" action="{{ route('fin.purchases.orders.bill', $po) }}">@csrf<x-fin.btn icon="document">Post supplier bill</x-fin.btn></form>
            @endif
        @endif
        <x-fin.btn variant="ghost" icon="printer" type="button" onclick="window.print()">Print</x-fin.btn>
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card>
                <dl class="fin-dl lg:grid-cols-4">
                    <div><dt>Order date</dt><dd>{{ fin_date($po->order_date) }}</dd></div>
                    <div><dt>Expected</dt><dd>{{ fin_date($po->expected_date) }}</dd></div>
                    <div><dt>Total</dt><dd class="font-semibold">{{ fin_money($po->total) }}</dd></div>
                    <div><dt>Request</dt><dd>@if ($po->request)<a class="fin-link" href="{{ route('fin.purchases.requests.show', $po->request) }}">{{ $po->request->number }}</a>@else — @endif</dd></div>
                </dl>
            </x-fin.card>

            @php $canReceive = fin_can('finance.prepare') && in_array($po->status, ['approved', 'partially_received']); @endphp
            <x-fin.card title="Lines" :subtitle="$canReceive ? 'Enter quantities received now and record the receipt.' : null" flush>
                <form method="POST" action="{{ route('fin.purchases.orders.receive', $po) }}">
                    @csrf
                    <div class="fin-scroll">
                        <table class="fin-table">
                            <thead><tr><th>Description</th><th>Account</th><th class="num">Ordered</th><th class="num">Received</th>@if ($canReceive)<th class="num">Receive now</th>@endif<th class="num">Net</th></tr></thead>
                            <tbody>
                            @foreach ($po->lines as $l)
                                @php $left = (float) $l->quantity - (float) $l->received_quantity; @endphp
                                <tr>
                                    <td class="max-w-xs truncate">{{ $l->description }}</td>
                                    <td>{{ $l->account?->name ?? '—' }}</td>
                                    <td class="num">{{ rtrim(rtrim(number_format($l->quantity, 2), '0'), '.') }}</td>
                                    <td class="num">{{ rtrim(rtrim(number_format($l->received_quantity, 2), '0'), '.') }}</td>
                                    @if ($canReceive)
                                        <td class="num"><input type="number" step="0.01" min="0" max="{{ $left }}" name="qty[{{ $l->id }}]" value="{{ $left > 0 ? $left : 0 }}" class="w-24 rounded-lg border-gray-300 text-right text-sm" aria-label="Receive quantity"></td>
                                    @endif
                                    <td class="num">{{ fin_amount($l->line_total) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot><tr><td colspan="{{ $canReceive ? 5 : 4 }}" class="text-right">Total incl. VAT</td><td class="num">{{ fin_money($po->total) }}</td></tr></tfoot>
                        </table>
                    </div>
                    @if ($canReceive)
                        <div class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-3 sm:items-end">
                            <x-fin.field label="Received on" name="received_on" type="date" required :value="today()->toDateString()" />
                            <x-fin.field label="Notes" name="notes" placeholder="Condition, delivery note no." />
                            <x-fin.btn variant="secondary" icon="tick">Record receipt</x-fin.btn>
                        </div>
                    @endif
                </form>
            </x-fin.card>

            <x-fin.card title="Receipts and bills" flush>
                @if ($po->receipts->isEmpty() && $po->bills->isEmpty())
                    <x-fin.empty title="Nothing received yet" icon="truck" />
                @else
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($po->receipts as $g)
                            <li class="flex items-center justify-between px-5 py-3"><span>{{ $g->number }} · received {{ fin_date($g->received_on) }} by {{ $g->receiver?->name }}</span><span class="text-xs text-gray-500">{{ $g->notes }}</span></li>
                        @endforeach
                        @foreach ($po->bills as $b)
                            <li class="flex items-center justify-between px-5 py-3"><a class="fin-link" href="{{ route('fin.payables.bills.show', $b) }}">Bill {{ $b->number }}</a><x-fin.badge :status="$b->status" /></li>
                        @endforeach
                    </ul>
                @endif
            </x-fin.card>
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$po" />
            <x-fin.attachments :owner="$po" />
        </div>
    </div>
</x-fin.layout>
