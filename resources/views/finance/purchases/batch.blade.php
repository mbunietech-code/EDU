<x-fin.layout :title="$batch->number" module="purchases" :crumbs="['Payment batches' => route('fin.purchases.index', ['tab' => 'batches']), $batch->number => null]">
    <x-fin.page-head :title="'Payment batch '.$batch->number" :subtitle="'From '.$batch->moneyAccount->name.' on '.fin_date($batch->payment_date)">
        <x-fin.badge :status="$batch->status" />
    </x-fin.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-fin.kpi label="Batch total" :value="fin_money($batch->total)" />
                <x-fin.kpi label="Account balance" :value="fin_money($balance)" :tone="$balance < (float) $batch->total && $batch->status !== 'released' ? 'bad' : 'default'" :hint="$batch->moneyAccount->name" />
                <x-fin.kpi label="Bills" :value="$batch->payments->count()" :hint="'Prepared by '.($batch->creator?->name ?? '—')" />
            </div>
            <x-fin.card title="Payments in this batch" flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Bill</th><th>Supplier</th><th>Pay to</th><th>Status</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($batch->payments as $p)
                            <tr>
                                <td><a class="fin-link" href="{{ route('fin.payables.bills.show', $p->bill) }}">{{ $p->bill->number }}</a></td>
                                <td>{{ $p->bill->supplier?->name }}</td>
                                <td class="text-xs text-gray-600">{{ $p->bill->supplier?->bank_name ?? '' }} {{ $p->bill->supplier?->maskedBankAccount() }}</td>
                                <td><x-fin.badge :status="$p->status" /></td>
                                <td class="num">{{ fin_amount($p->amount) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-fin.card>
            @if ($batch->status === 'approved' && fin_can('finance.post'))
                <x-fin.card title="Release payment" subtitle="Posts each payment to the ledger and marks the bills paid.">
                    <p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">This local build does not connect to a bank or mobile money provider. Release after (or while) you make the transfers, and enter the bank or transaction reference.</p>
                    <form method="POST" action="{{ route('fin.purchases.batches.release', $batch) }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        @csrf
                        <x-fin.field label="Bank / transaction reference" name="reference" maxlength="120" class="flex-1" />
                        <x-fin.btn variant="success" icon="banknotes" data-confirm="Release and post this payment batch?">Release batch</x-fin.btn>
                    </form>
                </x-fin.card>
            @endif
            @if ($batch->status === 'released')
                <x-fin.card title="Released">
                    <p class="text-sm text-gray-700">Released by {{ $batch->releaser?->name }} on {{ $batch->released_at?->format('d M Y H:i') }}.</p>
                </x-fin.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$batch" />
            @if ($batch->notes)<x-fin.card title="Notes"><p class="text-sm text-gray-700">{{ $batch->notes }}</p></x-fin.card>@endif
        </div>
    </div>
</x-fin.layout>
