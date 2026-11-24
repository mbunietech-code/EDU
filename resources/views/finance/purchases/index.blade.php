<x-fin.layout title="Payments & purchases" module="purchases">
    <x-fin.page-head no="05" title="Payments & purchases" subtitle="Purchase-to-pay: request → approval → order → receipt → supplier invoice → payment batch.">
        @if (fin_can('finance.prepare'))
            <x-fin.btn variant="secondary" icon="banknotes" :href="route('fin.purchases.batches.create')">Payment batch</x-fin.btn>
            <x-fin.btn variant="secondary" icon="document" :href="route('fin.purchases.orders.create')">Purchase order</x-fin.btn>
            <x-fin.btn icon="plus" :href="route('fin.purchases.requests.create')">Request purchase</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Open commitments" :value="fin_money($openCommitments)" hint="Approved orders not yet received" />
        <x-fin.kpi label="Paid this month" :value="fin_money($thisMonth)" hint="Released payment batches" />
        <x-fin.kpi label="Pending / alerts" :value="$pending.' awaiting approval'" hint="Requests, orders and batches" :tone="$pending ? 'warn' : 'default'" :href="route('fin.approvals.index')" />
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['pipeline' => 'Pipeline', 'requests' => 'Purchase requests', 'orders' => 'Purchase orders', 'receipts' => 'Goods / services receipt', 'invoices' => 'Vendor invoices', 'batches' => 'Payment batches']" />
    </div>

    @if ($tab === 'pipeline')
        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            @foreach ($stages as $label => [$count, $url])
                <a href="{{ $url }}" class="rounded-xl border border-gray-200 bg-white p-4 hover:border-indigo-300">
                    <p class="text-2xl font-bold tabular-nums {{ $count ? 'text-gray-900' : 'text-gray-400' }}">{{ $count }}</p>
                    <p class="mt-1 text-xs font-medium text-gray-600">{{ $label }}</p>
                </a>
            @endforeach
        </div>
        <x-fin.card title="Recent purchase orders" class="mt-6" flush>
            @if ($recent->isEmpty())
                <x-fin.empty title="No purchase orders yet" icon="cart">Start with a purchase request. Once approved it can be turned into an order.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Order</th><th>Supplier</th><th>Date</th><th>Status</th><th class="num">Total</th></tr></thead>
                        <tbody>
                        @foreach ($recent as $po)
                            <tr><td><a class="fin-link" href="{{ route('fin.purchases.orders.show', $po) }}">{{ $po->number }}</a></td><td>{{ $po->supplier?->name }}</td><td>{{ fin_date($po->order_date) }}</td><td><x-fin.badge :status="$po->status" /></td><td class="num">{{ fin_amount($po->total) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>
    @else
        <x-fin.card flush>
            @if (in_array($tab, ['requests', 'orders', 'batches']))
                <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    @if ($tab !== 'batches')<input name="q" value="{{ request('q') }}" placeholder="Number, title or supplier" class="rounded-lg border-gray-300 text-sm sm:w-64" aria-label="Search">@endif
                    <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status">
                        <option value="">All statuses</option>
                        @foreach (['draft' => 'Draft', 'pending_approval' => 'Awaiting approval', 'approved' => 'Approved', 'returned' => 'Returned', 'rejected' => 'Rejected'] + ($tab === 'orders' ? ['received' => 'Received', 'billed' => 'Billed'] : []) + ($tab === 'requests' ? ['ordered' => 'Ordered'] : []) + ($tab === 'batches' ? ['released' => 'Released'] : []) as $k => $v)
                            <option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                    <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
                </form>
            @endif
            @if ($list->isEmpty())
                <x-fin.empty title="Nothing here yet" icon="cart" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        @if ($tab === 'requests')
                            <thead><tr><th>Request</th><th>Title</th><th>Cost centre</th><th>Requested by</th><th>Needed by</th><th>Status</th><th class="num">Estimate</th></tr></thead>
                            <tbody>
                            @foreach ($list as $r)
                                <tr><td><a class="fin-link" href="{{ route('fin.purchases.requests.show', $r) }}">{{ $r->number }}</a></td><td class="max-w-xs truncate">{{ $r->title }}</td><td>{{ $r->department?->name ?? '—' }}</td><td>{{ $r->requester?->name }}</td><td>{{ fin_date($r->needed_by) }}</td><td><x-fin.badge :status="$r->status" /></td><td class="num">{{ fin_amount($r->estimated_total) }}</td></tr>
                            @endforeach
                            </tbody>
                        @elseif ($tab === 'orders')
                            <thead><tr><th>Order</th><th>Supplier</th><th>Order date</th><th>Expected</th><th>Status</th><th class="num">Total</th></tr></thead>
                            <tbody>
                            @foreach ($list as $po)
                                <tr><td><a class="fin-link" href="{{ route('fin.purchases.orders.show', $po) }}">{{ $po->number }}</a></td><td>{{ $po->supplier?->name }}</td><td>{{ fin_date($po->order_date) }}</td><td>{{ fin_date($po->expected_date) }}</td><td><x-fin.badge :status="$po->status" /></td><td class="num">{{ fin_amount($po->total) }}</td></tr>
                            @endforeach
                            </tbody>
                        @elseif ($tab === 'receipts')
                            <thead><tr><th>Receipt</th><th>Order</th><th>Supplier</th><th>Received</th><th>By</th><th>Lines</th></tr></thead>
                            <tbody>
                            @foreach ($list as $g)
                                <tr><td>{{ $g->number }}</td><td><a class="fin-link" href="{{ route('fin.purchases.orders.show', $g->order) }}">{{ $g->order->number }}</a></td><td>{{ $g->order->supplier?->name }}</td><td>{{ fin_date($g->received_on) }}</td><td>{{ $g->receiver?->name }}</td><td>{{ count($g->lines ?? []) }}</td></tr>
                            @endforeach
                            </tbody>
                        @elseif ($tab === 'invoices')
                            <thead><tr><th>Bill</th><th>Supplier</th><th>Supplier invoice</th><th>Due</th><th>Status</th><th class="num">Total</th></tr></thead>
                            <tbody>
                            @foreach ($list as $b)
                                <tr><td><a class="fin-link" href="{{ route('fin.payables.bills.show', $b) }}">{{ $b->number }}</a></td><td>{{ $b->supplier?->name }}</td><td>{{ $b->supplier_invoice_number ?? '—' }}</td><td>{{ fin_date($b->due_date) }}</td><td><x-fin.badge :status="$b->status" /></td><td class="num">{{ fin_amount($b->total) }}</td></tr>
                            @endforeach
                            </tbody>
                        @else
                            <thead><tr><th>Batch</th><th>Pay from</th><th>Date</th><th>Bills</th><th>Prepared by</th><th>Status</th><th class="num">Total</th></tr></thead>
                            <tbody>
                            @foreach ($list as $b)
                                <tr><td><a class="fin-link" href="{{ route('fin.purchases.batches.show', $b) }}">{{ $b->number }}</a></td><td>{{ $b->moneyAccount?->name }}</td><td>{{ fin_date($b->payment_date) }}</td><td>{{ $b->payments_count }}</td><td>{{ $b->creator?->name }}</td><td><x-fin.badge :status="$b->status" /></td><td class="num">{{ fin_amount($b->total) }}</td></tr>
                            @endforeach
                            </tbody>
                        @endif
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $list->links() }}</div>
            @endif
        </x-fin.card>
    @endif
</x-fin.layout>
