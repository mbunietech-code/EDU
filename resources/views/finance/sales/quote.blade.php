<x-fin.layout :title="$quote->number" module="sales" :crumbs="['Quotes' => route('fin.sales.index', ['tab' => 'quotes']), $quote->number => null]">
    <x-fin.page-head :title="'Quote '.$quote->number" :subtitle="$quote->customer->name.' · valid until '.fin_date($quote->valid_until)">
        <x-fin.badge :status="$quote->status" />
        @if (fin_can('finance.prepare'))
            @if (in_array($quote->status, ['draft', 'sent']))
                <x-fin.btn variant="secondary" icon="pencil" :href="route('fin.sales.quotes.edit', $quote)">Edit</x-fin.btn>
                @foreach (['sent' => 'Mark sent', 'accepted' => 'Accepted', 'declined' => 'Declined'] as $s => $label)
                    @continue($quote->status === $s)
                    <form method="POST" action="{{ route('fin.sales.quotes.status', $quote) }}">@csrf<input type="hidden" name="status" value="{{ $s }}"><x-fin.btn variant="secondary">{{ $label }}</x-fin.btn></form>
                @endforeach
            @endif
            @if (in_array($quote->status, ['draft', 'sent', 'accepted']) && ! $quote->invoice_id)
                <form method="POST" action="{{ route('fin.sales.quotes.convert', $quote) }}">@csrf<x-fin.btn icon="document">Convert to invoice</x-fin.btn></form>
            @endif
        @endif
        @if ($quote->invoice)<x-fin.btn variant="secondary" :href="route('fin.sales.invoices.show', $quote->invoice)">Invoice {{ $quote->invoice->number }}</x-fin.btn>@endif
    </x-fin.page-head>
    <x-fin.card flush>
        <div class="fin-scroll">
            <table class="fin-table">
                <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit price</th><th>VAT</th><th class="num">Net</th></tr></thead>
                <tbody>
                @foreach ($quote->lines as $l)
                    <tr><td>{{ $l->description }}</td><td class="num">{{ rtrim(rtrim(number_format($l->quantity, 2), '0'), '.') }}</td><td class="num">{{ fin_amount($l->unit_price) }}</td><td>{{ $l->taxCode?->label() ?? '—' }}</td><td class="num">{{ fin_amount($l->line_total) }}</td></tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="4" class="text-right">Subtotal</td><td class="num">{{ fin_amount($quote->subtotal) }}</td></tr>
                    <tr><td colspan="4" class="text-right">VAT</td><td class="num">{{ fin_amount($quote->tax_total) }}</td></tr>
                    <tr><td colspan="4" class="text-right">Total</td><td class="num">{{ fin_money($quote->total) }}</td></tr>
                </tfoot>
            </table>
        </div>
    </x-fin.card>
    @if ($quote->notes)<x-fin.card title="Notes" class="mt-6"><p class="whitespace-pre-line text-sm">{{ $quote->notes }}</p></x-fin.card>@endif
</x-fin.layout>
