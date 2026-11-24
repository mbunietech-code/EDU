<x-fin.layout title="Payment batch" module="purchases" :crumbs="['Payment batch' => null]">
    <x-fin.page-head title="New payment batch" subtitle="Choose approved bills to pay together. The batch is approved, then released (posted) by someone with posting rights." />
    @if ($bills->isEmpty())
        <x-fin.card><x-fin.empty title="No approved bills to pay" icon="banknotes">Bills must be approved before they can be scheduled for payment.</x-fin.empty></x-fin.card>
    @elseif (! $moneyOptions)
        <x-fin.card><x-fin.empty title="No money account to pay from" icon="wallet"><a class="fin-link" href="{{ route('fin.money.index') }}">Create a money account</a></x-fin.empty></x-fin.card>
    @else
        @php
            $selInit = $bills->mapWithKeys(fn ($r) => [$r['bill']->id => $preselect === $r['bill']->id])->all();
            $amtInit = $bills->mapWithKeys(fn ($r) => [$r['bill']->id => $r['free']])->all();
        @endphp
        <form method="POST" action="{{ route('fin.purchases.batches.store') }}" class="space-y-6"
              x-data="{ sel: {{ json_encode((object) $selInit) }}, amt: {{ json_encode((object) $amtInit) }}, total() { return Object.keys(this.sel).filter(k => this.sel[k]).reduce((s, k) => s + (Number(this.amt[k]) || 0), 0) } }">
            @csrf
            <x-fin.card title="Bills" flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th class="w-10"><span class="sr-only">Pay</span></th><th>Bill</th><th>Supplier</th><th>Due</th><th class="num">Left to pay</th><th class="num">Pay now</th></tr></thead>
                        <tbody>
                        @foreach ($bills as $r)
                            @php $b = $r['bill']; @endphp
                            <tr>
                                <td><input type="checkbox" name="include[]" value="{{ $b->id }}" x-model="sel[{{ $b->id }}]" class="rounded border-gray-300 text-indigo-600" aria-label="Pay {{ $b->number }}"></td>
                                <td><a class="fin-link" href="{{ route('fin.payables.bills.show', $b) }}">{{ $b->number }}</a></td>
                                <td>{{ $b->supplier?->name }}<span class="block text-xs text-gray-500">{{ $b->supplier?->bank_name ?? 'No approved bank details' }}</span></td>
                                <td class="{{ $b->isOverdue() ? 'text-red-700' : '' }}">{{ fin_date($b->due_date) }}</td>
                                <td class="num">{{ fin_amount($r['free']) }}</td>
                                <td class="num"><input type="number" step="0.01" min="0" max="{{ $r['free'] }}" name="pay[{{ $b->id }}]" x-model.number="amt[{{ $b->id }}]" class="w-32 rounded-lg border-gray-300 text-right text-sm" aria-label="Amount for {{ $b->number }}"></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="5" class="text-right">Batch total</td><td class="num" x-text="'TZS ' + total().toLocaleString()"></td></tr></tfoot>
                    </table>
                </div>
            </x-fin.card>
            <x-fin.card title="Payment">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-fin.field label="Pay from" name="money_account_id" required :options="$moneyOptions" blank="Choose…" />
                    <x-fin.field label="Payment date" name="payment_date" type="date" required :value="today()->toDateString()" />
                    <x-fin.field label="Notes" name="notes" />
                </div>
                <div class="mt-4 flex justify-end"><x-fin.btn icon="send">Send batch for approval</x-fin.btn></div>
            </x-fin.card>
        </form>
    @endif
</x-fin.layout>
