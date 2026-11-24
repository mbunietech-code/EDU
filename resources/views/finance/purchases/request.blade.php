<x-fin.layout :title="$pr->number" module="purchases" :crumbs="['Requests' => route('fin.purchases.index', ['tab' => 'requests']), $pr->number => null]">
    <x-fin.page-head :title="$pr->title" :subtitle="'Purchase request '.$pr->number.' · '.($pr->requester?->name ?? '')">
        <x-fin.badge :status="$pr->status" />
        @if (fin_can('finance.prepare'))
            @if (in_array($pr->status, ['draft', 'returned']))
                <x-fin.btn variant="secondary" icon="pencil" :href="route('fin.purchases.requests.edit', $pr)">Edit</x-fin.btn>
                <form method="POST" action="{{ route('fin.purchases.requests.submit', $pr) }}">@csrf<x-fin.btn icon="send">Send for approval</x-fin.btn></form>
            @endif
            @if ($pr->status === 'approved')
                <x-fin.btn icon="document" :href="route('fin.purchases.orders.create', ['request' => $pr->id])">Create purchase order</x-fin.btn>
            @endif
        @endif
    </x-fin.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card>
                <dl class="fin-dl lg:grid-cols-4">
                    <div><dt>Estimated total</dt><dd class="font-semibold">{{ fin_money($pr->estimated_total) }}</dd></div>
                    <div><dt>Cost centre</dt><dd>{{ $pr->department?->name ?? '—' }}</dd></div>
                    <div><dt>Needed by</dt><dd>{{ fin_date($pr->needed_by) }}</dd></div>
                    <div><dt>Supplier</dt><dd>{{ $pr->supplier?->name ?? 'Not decided' }}</dd></div>
                    @if ($pr->justification)<div class="sm:col-span-2 lg:col-span-4"><dt>Justification</dt><dd class="whitespace-pre-line">{{ $pr->justification }}</dd></div>@endif
                    @if ($pr->order)<div><dt>Purchase order</dt><dd><a class="fin-link" href="{{ route('fin.purchases.orders.show', $pr->order) }}">{{ $pr->order->number }}</a></dd></div>@endif
                </dl>
            </x-fin.card>
            <x-fin.card title="Items" flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Item</th><th class="num">Qty</th><th class="num">Unit cost</th><th class="num">Total</th></tr></thead>
                        <tbody>
                        @foreach ($pr->items as $i)
                            <tr><td>{{ $i->description }}</td><td class="num">{{ rtrim(rtrim(number_format($i->quantity, 2), '0'), '.') }}</td><td class="num">{{ fin_amount($i->unit_cost) }}</td><td class="num">{{ fin_amount($i->line_total) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-fin.card>
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$pr" />
            <x-fin.attachments :owner="$pr" title="Quotations & documents" />
        </div>
    </div>
</x-fin.layout>
