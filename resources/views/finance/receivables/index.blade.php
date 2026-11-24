<x-fin.layout title="Debtors" module="receivables">
    <x-fin.page-head no="07" title="Debtors / accounts receivable" subtitle="Customers who owe MbunieHub: balances, partial payments, instalment plans, aging and reminders.">
        @if (fin_can('finance.prepare'))
            <x-fin.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'customer-new')">Add customer</x-fin.btn>
            <x-fin.btn icon="banknotes" :href="route('fin.sales.index', ['status' => 'issued'])">Record collection</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Total receivable" :value="fin_money($aging['total'])" hint="Issued invoices not yet paid" />
        <x-fin.kpi label="Collected this month" :value="fin_money($collected)" tone="good" />
        <x-fin.kpi label="Pending / alerts" :value="$overdue->count().' overdue'" :hint="fin_money($overdue->sum(fn ($i) => $i->balance())).' past due'" :tone="$overdue->count() ? 'bad' : 'default'" :href="route('fin.receivables.index', ['tab' => 'overdue'])" />
    </div>

    <x-fin.card title="Collection pipeline" subtitle="Receivables by how late they are" class="mt-6">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach ($pipeline as $label => $v)
                <div class="rounded-lg border {{ $loop->first ? 'border-gray-200' : ($loop->index >= 3 ? 'border-red-200 bg-red-50/40' : 'border-amber-200 bg-amber-50/40') }} px-4 py-3">
                    <p class="text-xs font-medium text-gray-500">{{ $label }}</p>
                    <p class="mt-1 text-base font-semibold tabular-nums">{{ fin_short($v) }}</p>
                    <div class="mt-2 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $loop->first ? 'bg-indigo-500' : ($loop->index >= 3 ? 'bg-red-500' : 'bg-amber-500') }}" style="width: {{ $aging['total'] > 0 ? round($v / $aging['total'] * 100) : 0 }}%"></div></div>
                </div>
            @endforeach
        </div>
    </x-fin.card>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['balances' => 'Customer balances', 'overdue' => 'Overdue list', 'partial' => 'Partial payments', 'installments' => 'Instalment plans', 'aging' => 'Aging detail', 'reminders' => 'Reminders', 'customers' => 'All customers']" />
    </div>

    @if ($tab === 'overdue')
        <x-fin.card flush>
            @if ($overdue->isEmpty())
                <x-fin.empty title="No overdue invoices" icon="check" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="num">Days late</th><th>Last reminder</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($overdue as $i)
                            <tr>
                                <td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $i) }}">{{ $i->number }}</a></td>
                                <td>{{ $i->customer?->name }}<span class="block text-xs text-gray-500">{{ $i->customer?->phone }}</span></td>
                                <td>{{ fin_date($i->due_date) }}</td>
                                <td class="num font-medium text-red-700">{{ $i->daysOverdue() }}</td>
                                <td class="text-xs">{{ $i->reminders()->latest('id')->first()?->created_at?->diffForHumans() ?? 'Never' }}</td>
                                <td class="num font-semibold">{{ fin_amount($i->balance()) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'aging')
        <x-fin.card flush>
            @if (! $aging['rows'])
                <x-fin.empty title="Nothing outstanding" icon="check" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Customer</th><th>Invoice</th><th>Due</th><th>Bucket</th><th class="num">Days</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($aging['rows'] as $r)
                            <tr><td>{{ $r['name'] }}</td><td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $r['doc']) }}">{{ $r['number'] }}</a></td><td>{{ fin_date($r['due']) }}</td><td><x-fin.badge :status="$r['bucket'] === 'current' ? 'issued' : 'overdue'" :label="$r['bucket']" /></td><td class="num">{{ $r['days'] }}</td><td class="num">{{ fin_amount($r['balance']) }}</td></tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="5">Total</td><td class="num">{{ fin_amount($aging['total']) }}</td></tr></tfoot>
                    </table>
                </div>
            @endif
        </x-fin.card>
    @else
        <x-fin.card flush>
            @if (in_array($tab, ['balances', 'customers']))
                <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input name="q" value="{{ request('q') }}" placeholder="Customer name, code or email" class="rounded-lg border-gray-300 text-sm sm:w-64" aria-label="Search customers">
                    <x-fin.btn variant="secondary" icon="search">Search</x-fin.btn>
                </form>
            @endif
            @if ($data->isEmpty())
                <x-fin.empty :title="$tab === 'balances' ? 'No customer owes anything' : 'Nothing here yet'" icon="users" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        @if ($tab === 'balances')
                            <thead><tr><th>Customer</th><th>Contact</th><th>Oldest due</th><th class="num">Credit limit</th><th class="num">Balance</th></tr></thead>
                            <tbody>
                            @foreach ($data as $c)
                                <tr>
                                    <td><a class="fin-link" href="{{ route('fin.receivables.customers.show', $c) }}">{{ $c->name }}</a><span class="block text-xs text-gray-500">{{ $c->code }}</span></td>
                                    <td>{{ $c->phone ?? $c->email ?? '—' }}</td>
                                    <td class="{{ $c->oldest_due && $c->oldest_due < today()->toDateString() ? 'text-red-700' : '' }}">{{ fin_date($c->oldest_due) }}</td>
                                    <td class="num">{{ $c->credit_limit ? fin_amount($c->credit_limit) : '—' }}</td>
                                    <td class="num font-semibold {{ $c->credit_limit && $c->open_balance > $c->credit_limit ? 'text-red-700' : '' }}">{{ fin_amount($c->open_balance) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        @elseif ($tab === 'customers')
                            <thead><tr><th>Code</th><th>Customer</th><th>Type</th><th>Main-site member</th><th>Terms</th><th>Status</th><th class="num">Invoices</th></tr></thead>
                            <tbody>
                            @foreach ($data as $c)
                                <tr><td class="text-gray-500">{{ $c->code }}</td><td><a class="fin-link" href="{{ route('fin.receivables.customers.show', $c) }}">{{ $c->name }}</a></td><td>{{ ucfirst($c->type) }}</td><td>{{ $c->user?->email ?? '—' }}</td><td>{{ $c->payment_terms_days }} days</td><td><x-fin.badge :status="$c->status" /></td><td class="num">{{ $c->invoices_count }}</td></tr>
                            @endforeach
                            </tbody>
                        @elseif ($tab === 'partial')
                            <thead><tr><th>Invoice</th><th>Customer</th><th>Due</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead>
                            <tbody>
                            @foreach ($data as $i)
                                <tr><td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $i) }}">{{ $i->number }}</a></td><td>{{ $i->customer?->name }}</td><td class="{{ $i->isOverdue() ? 'text-red-700' : '' }}">{{ fin_date($i->due_date) }}</td><td class="num">{{ fin_amount($i->total) }}</td><td class="num">{{ fin_amount($i->amount_paid) }}</td><td class="num font-semibold">{{ fin_amount($i->balance()) }}</td></tr>
                            @endforeach
                            </tbody>
                        @elseif ($tab === 'installments')
                            <thead><tr><th>Due</th><th>Invoice</th><th>Customer</th><th>Instalment</th><th class="num">Amount</th><th class="num">Left</th></tr></thead>
                            <tbody>
                            @foreach ($data as $i)
                                <tr><td class="{{ $i->due_date->lt(today()) ? 'text-red-700' : '' }}">{{ fin_date($i->due_date) }}</td><td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $i->invoice) }}">{{ $i->invoice->number }}</a></td><td>{{ $i->invoice->customer?->name }}</td><td>#{{ $i->sequence }}</td><td class="num">{{ fin_amount($i->amount) }}</td><td class="num font-medium">{{ fin_amount($i->balance()) }}</td></tr>
                            @endforeach
                            </tbody>
                        @else
                            <thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th>Channel</th><th>Message</th><th>Status</th></tr></thead>
                            <tbody>
                            @foreach ($data as $r)
                                <tr><td>{{ $r->created_at->format('d M Y') }}</td><td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $r->invoice) }}">{{ $r->invoice->number }}</a></td><td>{{ $r->invoice->customer?->name }}</td><td>{{ strtoupper($r->channel) }}</td><td class="max-w-sm truncate">{{ $r->message }}</td><td><x-fin.badge :status="$r->status" /></td></tr>
                            @endforeach
                            </tbody>
                        @endif
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $data->links() }}</div>
            @endif
        </x-fin.card>
    @endif

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="customer-new" title="Add customer" width="max-w-2xl" :show="$errors->has('name') || $errors->has('member_email')">
            @include('finance.receivables.customer-form', ['action' => route('fin.receivables.customers.store'), 'customer' => null])
        </x-fin.modal>
    @endif
</x-fin.layout>
