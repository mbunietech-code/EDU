<x-fin.layout title="Creditors" module="payables">
    <x-fin.page-head no="04" title="Creditors / accounts payable" subtitle="Amounts MbunieHub owes suppliers: bills, due dates, aging and settlements.">
        @if (fin_can('finance.prepare'))
            <x-fin.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'supplier-new')">Add supplier</x-fin.btn>
            <x-fin.btn variant="secondary" icon="banknotes" :href="route('fin.purchases.batches.create')">Schedule payment</x-fin.btn>
            <x-fin.btn icon="plus" :href="route('fin.payables.bills.create')">Record bill</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Total payable" :value="fin_money($aging['total'])" hint="Approved bills not yet paid" />
        <x-fin.kpi label="Billed this month" :value="fin_money($thisMonth)" hint="Supplier bills dated this month" />
        <x-fin.kpi label="Pending / alerts" :value="$overdue.' overdue'" :hint="$pending.' bill(s) awaiting approval'" :tone="$overdue ? 'bad' : ($pending ? 'warn' : 'default')" :href="route('fin.payables.index', ['filter' => 'overdue'])" />
    </div>

    <x-fin.card title="Payables aging" class="mt-6">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach ($aging['buckets'] as $b => $v)
                <div class="rounded-lg border {{ $b === 'current' ? 'border-gray-200' : ($b === '90+' || $b === '61-90' ? 'border-red-200 bg-red-50/40' : 'border-amber-200 bg-amber-50/40') }} px-4 py-3">
                    <p class="text-xs font-medium text-gray-500">{{ $b === 'current' ? 'Not yet due' : $b.' days late' }}</p>
                    <p class="mt-1 text-base font-semibold tabular-nums text-gray-900">{{ fin_short($v) }}</p>
                </div>
            @endforeach
        </div>
    </x-fin.card>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['bills' => 'Bills', 'suppliers' => 'Supplier profiles', 'due' => 'Due dates', 'settlements' => 'Settlements']" />
    </div>

    @if ($tab === 'bills')
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="bills">
                <input name="q" value="{{ request('q') }}" placeholder="Bill no., supplier invoice, supplier" class="rounded-lg border-gray-300 text-sm sm:w-64" aria-label="Search bills">
                <select name="filter" class="rounded-lg border-gray-300 text-sm" aria-label="Status">
                    <option value="">All bills</option>
                    @foreach (['draft' => 'Draft / returned', 'pending' => 'Awaiting approval', 'open' => 'Approved, unpaid', 'overdue' => 'Overdue', 'paid' => 'Paid'] as $k => $v)
                        <option value="{{ $k }}" @selected(request('filter') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
                <select name="supplier" class="rounded-lg border-gray-300 text-sm" aria-label="Supplier">
                    <option value="">All suppliers</option>
                    @foreach ($supplierOptions as $id => $n)<option value="{{ $id }}" @selected((string) request('supplier') === (string) $id)>{{ $n }}</option>@endforeach
                </select>
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
                @if (request()->hasAny(['q', 'filter', 'supplier']))<a href="{{ route('fin.payables.index') }}" class="fin-link text-sm">Clear</a>@endif
            </form>
            @if ($bills->isEmpty())
                <x-fin.empty title="No bills found" icon="truck">Record supplier bills here or create them from a received purchase order.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Bill</th><th>Supplier</th><th>Bill date</th><th>Due</th><th>Status</th><th class="num">Total</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($bills as $b)
                            <tr>
                                <td><a class="fin-link" href="{{ route('fin.payables.bills.show', $b) }}">{{ $b->number }}</a>@if ($b->supplier_invoice_number)<span class="block text-xs text-gray-500">{{ $b->supplier_invoice_number }}</span>@endif</td>
                                <td class="max-w-[14rem] truncate">{{ $b->supplier?->name }}</td>
                                <td>{{ fin_date($b->bill_date) }}</td>
                                <td class="{{ $b->isOverdue() ? 'font-medium text-red-700' : '' }}">{{ fin_date($b->due_date) }}</td>
                                <td><x-fin.badge :status="$b->isOverdue() ? 'overdue' : $b->status" /></td>
                                <td class="num">{{ fin_amount($b->total) }}</td>
                                <td class="num font-medium">{{ in_array($b->status, \App\Finance\Models\Bill::OPEN_STATUSES) ? fin_amount($b->balance()) : '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $bills->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'suppliers')
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="suppliers">
                <input name="q" value="{{ request('q') }}" placeholder="Name, code or TIN" class="rounded-lg border-gray-300 text-sm sm:w-64" aria-label="Search suppliers">
                <x-fin.btn variant="secondary" icon="search">Search</x-fin.btn>
            </form>
            @if ($suppliers->isEmpty())
                <x-fin.empty title="No suppliers yet" icon="users">Add the vendors MbunieHub buys from (hosting, internet, rent, printing, marketing).</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Code</th><th>Supplier</th><th>Contact</th><th>TIN</th><th>Terms</th><th>Status</th><th class="num">Bills</th><th class="num">Owed</th></tr></thead>
                        <tbody>
                        @foreach ($suppliers as $s)
                            <tr>
                                <td class="text-gray-500">{{ $s->code }}</td>
                                <td><a class="fin-link" href="{{ route('fin.payables.suppliers.show', $s) }}">{{ $s->name }}</a></td>
                                <td>{{ $s->contact_person ?? '—' }}<span class="block text-xs text-gray-500">{{ $s->phone }}</span></td>
                                <td>{{ $s->tin ?? '—' }}</td>
                                <td>{{ $s->payment_terms_days }} days</td>
                                <td><x-fin.badge :status="$s->status" /></td>
                                <td class="num">{{ $s->bills_count }}</td>
                                <td class="num font-medium">{{ fin_amount($s->outstanding()) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $suppliers->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'due')
        @if ($due->isEmpty())
            <x-fin.card><x-fin.empty title="Nothing to pay" icon="calendar">There are no approved, unpaid bills.</x-fin.empty></x-fin.card>
        @else
            <div class="space-y-5">
                @foreach (['Overdue', 'Due within 7 days', 'Due within 30 days', 'Later'] as $group)
                    @continue(! isset($due[$group]))
                    <x-fin.card :title="$group" :subtitle="fin_money($due[$group]->sum(fn ($b) => $b->balance()))" flush>
                        <div class="fin-scroll">
                            <table class="fin-table">
                                <thead><tr><th>Due</th><th>Bill</th><th>Supplier</th><th class="num">Balance</th></tr></thead>
                                <tbody>
                                @foreach ($due[$group] as $b)
                                    <tr>
                                        <td class="{{ $group === 'Overdue' ? 'text-red-700' : '' }}">{{ fin_date($b->due_date) }}</td>
                                        <td><a class="fin-link" href="{{ route('fin.payables.bills.show', $b) }}">{{ $b->number }}</a></td>
                                        <td>{{ $b->supplier?->name }}</td>
                                        <td class="num font-medium">{{ fin_amount($b->balance()) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-fin.card>
                @endforeach
            </div>
        @endif
    @else
        <x-fin.card flush>
            @if ($settlements->isEmpty())
                <x-fin.empty title="No settlements yet" icon="banknotes">Payments appear here once a payment batch is released.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Bill</th><th>Supplier</th><th>Batch</th><th>From</th><th>Status</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($settlements as $p)
                            <tr>
                                <td>{{ fin_date($p->paid_on ?? $p->created_at) }}</td>
                                <td><a class="fin-link" href="{{ route('fin.payables.bills.show', $p->bill) }}">{{ $p->bill->number }}</a></td>
                                <td>{{ $p->bill->supplier?->name }}</td>
                                <td>@if ($p->batch)<a class="fin-link" href="{{ route('fin.purchases.batches.show', $p->batch) }}">{{ $p->batch->number }}</a>@else — @endif</td>
                                <td>{{ $p->moneyAccount?->name ?? '—' }}</td>
                                <td><x-fin.badge :status="$p->status" /></td>
                                <td class="num">{{ fin_amount($p->amount) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $settlements->links() }}</div>
            @endif
        </x-fin.card>
    @endif

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="supplier-new" title="Add supplier" width="max-w-2xl" :show="$errors->has('name') || $errors->has('payment_terms_days')">
            @include('finance.payables.supplier-form', ['action' => route('fin.payables.suppliers.store'), 'supplier' => null])
        </x-fin.modal>
    @endif
</x-fin.layout>
