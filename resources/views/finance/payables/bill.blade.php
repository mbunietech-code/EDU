<x-fin.layout :title="$bill->number" module="payables" :crumbs="[$bill->number => null]">
    <x-fin.page-head :title="'Bill '.$bill->number" :subtitle="$bill->supplier?->name.($bill->supplier_invoice_number ? ' · supplier invoice '.$bill->supplier_invoice_number : '')">
        <x-fin.badge :status="$bill->isOverdue() ? 'overdue' : $bill->status" />
        @if (fin_can('finance.prepare'))
            @if (in_array($bill->status, ['draft', 'returned']))
                <x-fin.btn variant="secondary" icon="pencil" :href="route('fin.payables.bills.edit', $bill)">Edit</x-fin.btn>
                <form method="POST" action="{{ route('fin.payables.bills.submit', $bill) }}">@csrf<x-fin.btn icon="send">Send for approval</x-fin.btn></form>
            @endif
            @if (in_array($bill->status, \App\Finance\Models\Bill::OPEN_STATUSES))
                <x-fin.btn icon="banknotes" :href="route('fin.purchases.batches.create', ['bill' => $bill->id])">Schedule payment</x-fin.btn>
            @endif
            @if (in_array($bill->status, ['draft', 'returned', 'rejected', 'approved']) && (float) $bill->amount_paid == 0)
                <x-fin.btn variant="ghost" icon="ban" type="button" x-data x-on:click="$dispatch('open-modal', 'bill-void')">Void</x-fin.btn>
            @endif
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card>
                <dl class="fin-dl lg:grid-cols-4">
                    <div><dt>Bill date</dt><dd>{{ fin_date($bill->bill_date) }}</dd></div>
                    <div><dt>Due date</dt><dd class="{{ $bill->isOverdue() ? 'font-medium text-red-700' : '' }}">{{ fin_date($bill->due_date) }}</dd></div>
                    <div><dt>Total payable</dt><dd class="font-semibold">{{ fin_money($bill->total) }}</dd></div>
                    <div><dt>Balance</dt><dd class="font-semibold">{{ fin_money($bill->balance()) }}</dd></div>
                    <div><dt>Supplier</dt><dd><a class="fin-link" href="{{ route('fin.payables.suppliers.show', $bill->supplier) }}">{{ $bill->supplier->name }}</a></dd></div>
                    <div><dt>Cost centre</dt><dd>{{ $bill->department?->name ?? '—' }}</dd></div>
                    <div><dt>Purchase order</dt><dd>@if ($bill->purchaseOrder)<a class="fin-link" href="{{ route('fin.purchases.orders.show', $bill->purchaseOrder) }}">{{ $bill->purchaseOrder->number }}</a>@else — @endif</dd></div>
                    <div><dt>Source</dt><dd>{{ $bill->source_system ? ucfirst(str_replace('_', ' ', $bill->source_system)).' '.$bill->source_reference : 'Finance' }}</dd></div>
                </dl>
            </x-fin.card>

            <x-fin.card title="Lines" flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Description</th><th>Account</th><th class="num">Qty</th><th class="num">Unit cost</th><th class="num">VAT</th><th class="num">WHT</th><th class="num">Net</th></tr></thead>
                        <tbody>
                        @foreach ($bill->lines as $l)
                            <tr>
                                <td class="max-w-xs truncate">{{ $l->description }}</td>
                                <td>{{ $l->account?->label() }}</td>
                                <td class="num">{{ rtrim(rtrim(number_format($l->quantity, 2), '0'), '.') }}</td>
                                <td class="num">{{ fin_amount($l->unit_cost) }}</td>
                                <td class="num">{{ (float) $l->tax_amount ? fin_amount($l->tax_amount) : '—' }}</td>
                                <td class="num">{{ (float) $l->withholding_amount ? fin_amount($l->withholding_amount) : '—' }}</td>
                                <td class="num">{{ fin_amount($l->line_total) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td colspan="6" class="text-right">Subtotal</td><td class="num">{{ fin_amount($bill->subtotal) }}</td></tr>
                            <tr><td colspan="6" class="text-right">VAT</td><td class="num">{{ fin_amount($bill->tax_total) }}</td></tr>
                            @if ((float) $bill->withholding_total)<tr><td colspan="6" class="text-right">Withholding (deducted)</td><td class="num">-{{ fin_amount($bill->withholding_total) }}</td></tr>@endif
                            <tr><td colspan="6" class="text-right">Payable to supplier</td><td class="num">{{ fin_money($bill->total) }}</td></tr>
                        </tfoot>
                    </table>
                </div>
            </x-fin.card>

            <x-fin.card title="Payments" flush>
                @if ($bill->payments->isEmpty())
                    <x-fin.empty title="No payments yet" icon="banknotes" />
                @else
                    <div class="fin-scroll">
                        <table class="fin-table">
                            <thead><tr><th>Date</th><th>Batch</th><th>From</th><th>Reference</th><th>Status</th><th class="num">Amount</th></tr></thead>
                            <tbody>
                            @foreach ($bill->payments as $p)
                                <tr>
                                    <td>{{ fin_date($p->paid_on ?? $p->created_at) }}</td>
                                    <td>@if ($p->batch)<a class="fin-link" href="{{ route('fin.purchases.batches.show', $p->batch) }}">{{ $p->batch->number }}</a>@endif</td>
                                    <td>{{ $p->moneyAccount?->name }}</td>
                                    <td>{{ $p->reference ?? '—' }}</td>
                                    <td><x-fin.badge :status="$p->status" /></td>
                                    <td class="num">{{ fin_amount($p->amount) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-fin.card>

            @if ($bill->journal)
                <x-fin.card title="Ledger posting" :subtitle="$bill->journal->number.' · '.$bill->journal->status" flush>
                    @include('finance.partials.journal-lines', ['lines' => $bill->journal->lines])
                </x-fin.card>
            @endif
            @if ($bill->notes)
                <x-fin.card title="Notes"><p class="whitespace-pre-line text-sm text-gray-700">{{ $bill->notes }}</p></x-fin.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$bill" />
            <x-fin.attachments :owner="$bill" title="Supplier invoice & documents" />
            <x-fin.card title="Record">
                <p class="text-xs text-gray-500">Created by {{ $bill->creator?->name ?? '—' }} on {{ $bill->created_at->format('d M Y H:i') }}@if ($bill->approver)<br>Approved by {{ $bill->approver->name }} on {{ $bill->approved_at?->format('d M Y H:i') }}@endif</p>
            </x-fin.card>
        </div>
    </div>

    <x-fin.modal name="bill-void" title="Void bill {{ $bill->number }}">
        <form method="POST" action="{{ route('fin.payables.bills.void', $bill) }}" class="space-y-4">
            @csrf
            <p class="text-sm text-gray-600">An approved bill is reversed in the ledger with your reason. The original stays in the audit trail.</p>
            <x-fin.field label="Reason" name="reason" type="textarea" required />
            <div class="flex justify-end"><x-fin.btn variant="danger" data-confirm="Void this bill?">Void bill</x-fin.btn></div>
        </form>
    </x-fin.modal>
</x-fin.layout>
