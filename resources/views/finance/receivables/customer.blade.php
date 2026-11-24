<x-fin.layout :title="$customer->name" module="receivables" :crumbs="['Customers' => route('fin.receivables.index', ['tab' => 'customers']), $customer->name => null]">
    <x-fin.page-head :title="$customer->name" :subtitle="$customer->code.' · '.ucfirst($customer->type).' · '.$customer->payment_terms_days.'-day terms'">
        <x-fin.badge :status="$customer->status" />
        @if (fin_can('finance.prepare'))
            <x-fin.btn variant="secondary" icon="pencil" type="button" x-data x-on:click="$dispatch('open-modal', 'customer-edit')">Edit</x-fin.btn>
            <x-fin.btn icon="plus" :href="route('fin.sales.invoices.create', ['customer' => $customer->id])">New invoice</x-fin.btn>
        @endif
    </x-fin.page-head>
    @php $balance = $customer->balance(); @endphp
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Balance owed" :value="fin_money($balance)" :tone="$customer->credit_limit && $balance > (float) $customer->credit_limit ? 'bad' : 'default'" :hint="$customer->credit_limit ? 'Credit limit '.fin_money($customer->credit_limit) : 'No credit limit'" />
        <x-fin.kpi label="Invoiced to date" :value="fin_money($statement->sum('charge'))" />
        <x-fin.kpi label="Paid / credited" :value="fin_money($statement->sum('paid'))" tone="good" />
    </div>
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-fin.card title="Customer statement" subtitle="Invoices, credit notes and payments with running balance" class="lg:col-span-2" flush>
            @if ($statement->isEmpty())
                <x-fin.empty title="No issued invoices yet" icon="document" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Document</th><th>Details</th><th class="num">Charged</th><th class="num">Paid / credited</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($statement as $r)
                            <tr><td>{{ fin_date($r['date']) }}</td><td><a class="fin-link" href="{{ $r['url'] }}">{{ $r['doc'] }}</a></td><td>{{ $r['text'] }}</td><td class="num">{{ $r['charge'] ? fin_amount($r['charge']) : '' }}</td><td class="num">{{ $r['paid'] ? fin_amount($r['paid']) : '' }}</td><td class="num font-medium">{{ fin_amount($r['balance']) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>
        <div class="space-y-6">
            <x-fin.card title="Contact">
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-xs text-gray-500">Email</dt><dd>{{ $customer->email ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Phone</dt><dd>{{ $customer->phone ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">TIN</dt><dd>{{ $customer->tin ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Address</dt><dd>{{ $customer->address ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Main-site member</dt><dd>{{ $customer->user ? $customer->user->name.' ('.$customer->user->email.')' : 'Not linked' }}</dd></div>
                </dl>
            </x-fin.card>
            <x-fin.card title="Invoices" flush>
                @forelse ($invoices->take(10) as $i)
                    <a href="{{ route('fin.sales.invoices.show', $i) }}" class="flex items-center justify-between border-b border-gray-100 px-5 py-2.5 text-sm last:border-0 hover:bg-gray-50"><span>{{ $i->number }}</span><span class="flex items-center gap-2"><span class="tabular-nums">{{ fin_short($i->total) }}</span><x-fin.badge :status="$i->displayStatus()" /></span></a>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No invoices.</p>
                @endforelse
            </x-fin.card>
        </div>
    </div>
    @if (fin_can('finance.prepare'))
        <x-fin.modal name="customer-edit" title="Edit customer" width="max-w-2xl">
            @include('finance.receivables.customer-form', ['action' => route('fin.receivables.customers.update', $customer), 'customer' => $customer])
        </x-fin.modal>
    @endif
</x-fin.layout>
