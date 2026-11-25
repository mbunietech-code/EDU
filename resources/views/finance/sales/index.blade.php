<x-fin.layout title="Sales & invoicing" module="sales">
    <x-fin.page-head no="06" title="Sales & invoicing" subtitle="Sales of products and services: customers, quotes, invoices, credit notes and tax.">
        @if (fin_can('finance.prepare'))
            @if ($pendingImports)
                <x-fin.btn variant="secondary" icon="download" type="button" x-data x-on:click="$dispatch('open-modal', 'import-sales')">Import {{ $pendingImports }} main-site sale(s)</x-fin.btn>
            @endif
            <x-fin.btn variant="secondary" icon="document" :href="route('fin.sales.quotes.create')">New quote</x-fin.btn>
            <x-fin.btn icon="plus" :href="route('fin.sales.invoices.create')">Create invoice</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Invoiced this month" :value="fin_money($monthSales)" hint="Issued invoices dated this month" />
        <x-fin.kpi label="Collected this month" :value="fin_money($collected)" hint="Customer payments received" tone="good" />
        <x-fin.kpi label="Pending / alerts" :value="$collection['Overdue'].' overdue'" :hint="$drafts.' draft invoice(s)'.($pendingImports ? ' · '.$pendingImports.' main-site sale(s) to import' : '')" :tone="$collection['Overdue'] ? 'bad' : 'default'" :href="route('fin.sales.index', ['status' => 'overdue'])" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-fin.card title="Sales trend" subtitle="Revenue posted per month" class="xl:col-span-2">
            <x-fin.chart type="bar" height="h-56" :labels="array_column($trend, 'label')" :datasets="[['label' => 'Revenue', 'data' => array_column($trend, 'revenue'), 'color' => '#4f46e5']]" />
        </x-fin.card>
        <x-fin.card title="Collection status" subtitle="Invoices by payment state">
            <x-fin.chart type="doughnut" height="h-56" :money="false" :labels="array_keys($collection)" :datasets="[['label' => 'Invoices', 'data' => array_values($collection), 'backgroundColor' => ['#4b5563', '#9ca3af', '#4f46e5', '#ef4444']]]" />
        </x-fin.card>
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['invoices' => 'Invoices', 'quotes' => 'Quotes', 'credit' => 'Credit notes', 'products' => 'Products / services', 'tax' => 'Tax settings']" />
    </div>

    @if ($tab === 'invoices')
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input name="q" value="{{ request('q') }}" placeholder="Invoice no. or customer" class="rounded-lg border-gray-300 text-sm sm:w-56" aria-label="Search invoices">
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach (['draft' => 'Draft', 'issued' => 'Issued', 'partially_paid' => 'Partially paid', 'paid' => 'Paid', 'overdue' => 'Overdue', 'void' => 'Void'] as $k => $v)
                        <option value="{{ $k }}" @selected($status === $k)>{{ $v }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
                <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
                @if (request()->hasAny(['q', 'status', 'from', 'to']))<a href="{{ route('fin.sales.index') }}" class="fin-link text-sm">Clear</a>@endif
            </form>
            @if ($list->isEmpty())
                <x-fin.empty title="No invoices found" icon="document">Create an invoice, convert a quote, or import approved main-site sales.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Invoice</th><th>Customer</th><th>Issued</th><th>Due</th><th>Status</th><th class="num">Total</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($list as $i)
                            <tr>
                                <td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $i) }}">{{ $i->number }}</a></td>
                                <td class="max-w-[14rem] truncate">{{ $i->customer?->name }}</td>
                                <td>{{ fin_date($i->issue_date) }}</td>
                                <td class="{{ $i->isOverdue() ? 'font-medium text-red-700' : '' }}">{{ fin_date($i->due_date) }}</td>
                                <td><x-fin.badge :status="$i->displayStatus()" /></td>
                                <td class="num">{{ fin_amount($i->total) }}</td>
                                <td class="num font-medium">{{ in_array($i->status, ['draft', 'void']) ? '—' : fin_amount($i->balance()) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $list->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'quotes')
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="quotes">
                <input name="q" value="{{ request('q') }}" placeholder="Quote no. or customer" class="rounded-lg border-gray-300 text-sm sm:w-56" aria-label="Search quotes">
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach (['draft', 'sent', 'accepted', 'declined', 'converted'] as $k)<option value="{{ $k }}" @selected($status === $k)>{{ ucfirst($k) }}</option>@endforeach
                </select>
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
            </form>
            @if ($list->isEmpty())
                <x-fin.empty title="No quotes" icon="document">Quotes can be converted into invoices once accepted.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Quote</th><th>Customer</th><th>Date</th><th>Valid until</th><th>Status</th><th class="num">Total</th></tr></thead>
                        <tbody>
                        @foreach ($list as $q)
                            <tr><td><a class="fin-link" href="{{ route('fin.sales.quotes.show', $q) }}">{{ $q->number }}</a></td><td>{{ $q->customer?->name }}</td><td>{{ fin_date($q->quote_date) }}</td><td>{{ fin_date($q->valid_until) }}</td><td><x-fin.badge :status="$q->status" /></td><td class="num">{{ fin_amount($q->total) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $list->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'credit')
        <x-fin.card flush>
            @if ($list->isEmpty())
                <x-fin.empty title="No credit notes" icon="document">Issue a credit note from an invoice to correct or refund it. Each needs approval.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Credit note</th><th>Invoice</th><th>Customer</th><th>Date</th><th>Reason</th><th>Status</th><th class="num">Total</th></tr></thead>
                        <tbody>
                        @foreach ($list as $c)
                            <tr>
                                <td>{{ $c->number }}</td>
                                <td><a class="fin-link" href="{{ route('fin.sales.invoices.show', $c->invoice) }}">{{ $c->invoice->number }}</a></td>
                                <td>{{ $c->invoice->customer?->name }}</td>
                                <td>{{ fin_date($c->issue_date) }}</td>
                                <td class="max-w-xs truncate">{{ $c->reason }}</td>
                                <td>@if ($p = $c->pendingApproval())<a href="{{ route('fin.approvals.show', $p) }}"><x-fin.badge :status="$c->status" /></a>@else<x-fin.badge :status="$c->status" />@endif</td>
                                <td class="num">{{ fin_amount($c->total()) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $list->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'products')
        <x-fin.card title="Products and services" subtitle="From the main-site catalogue (read-only here). Revenue is from issued invoices." flush>
            @if ($list->isEmpty())
                <x-fin.empty title="No products in the catalogue" icon="document" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Product</th><th>Type</th><th>Status</th><th class="num">List price</th><th class="num">Invoiced revenue</th></tr></thead>
                        <tbody>
                        @foreach ($list as $p)
                            <tr><td>{{ $p->name }}</td><td>{{ $p->type ?? '—' }}</td><td><x-fin.badge :status="$p->status" /></td><td class="num">{{ fin_amount($p->price) }}</td><td class="num">{{ fin_amount($productSales[$p->id] ?? 0) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $list->links() }}</div>
            @endif
        </x-fin.card>
    @else
        <x-fin.card title="Tax codes" subtitle="Rates are settings, never hard-coded. Confirm them with a qualified Tanzanian accountant." flush>
            <x-slot:actions>@if (fin_can('finance.settings.manage'))<a href="{{ route('fin.tax.index', ['tab' => 'codes']) }}" class="fin-link text-xs">Manage tax codes</a>@endif</x-slot:actions>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Code</th><th>Name</th><th>Kind</th><th>Applies to</th><th class="num">Rate</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($list as $t)
                        <tr><td class="font-medium">{{ $t->code }}</td><td>{{ $t->name }}</td><td>{{ \App\Finance\Models\TaxCode::KINDS[$t->kind] ?? $t->kind }}</td><td>{{ ucfirst($t->applies_to) }}</td><td class="num">{{ rtrim(rtrim(number_format($t->rate, 2), '0'), '.') }}%</td><td><x-fin.badge :status="$t->is_active ? 'active' : 'inactive'" /></td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-fin.card>
    @endif

    @if (fin_can('finance.prepare') && $pendingImports)
        <x-fin.modal name="import-sales" title="Import main-site sales">
            <form method="POST" action="{{ route('fin.sales.import') }}" class="space-y-4">
                @csrf
                <p class="text-sm text-gray-600">New approved payments post by themselves to the account chosen for their method; the ones below are still waiting (no account chosen yet). {{ $pendingImports }} approved payment(s) from the main site (orders and payments tables) are not yet in the ledger. Each becomes a paid invoice for the member who paid, and is imported once only.</p>
                @php $labels = ['alipay' => 'Alipay', 'wechat_pay' => 'WeChat Pay', 'yas' => 'MIX by YAS', 'pesapal' => 'PesaPal', 'mpesa' => 'M-Pesa']; @endphp
                <div class="space-y-3">
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Which money account received each payment method?</p>
                    @foreach ($pendingByMethod as $method => $info)
                        <x-fin.field :label="($labels[$method] ?? ucfirst(str_replace('_', ' ', $method))).' · '.$info['count'].' payments · '.fin_money($info['total'])" :name="'methods['.$method.']'" :options="$moneyOptions" blank="Leave for later" />
                    @endforeach
                </div>
                <x-fin.field label="Only payments from (optional)" name="from" type="date" />
                <div class="flex justify-end"><x-fin.btn icon="download">Import</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
