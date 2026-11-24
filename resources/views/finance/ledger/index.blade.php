<x-fin.layout title="Chart of accounts & general ledger" module="ledger">
    <x-fin.page-head no="12" title="Chart of accounts & general ledger" subtitle="Account hierarchy, journal entries, fiscal periods and posting rules. The ledger is the source of truth.">
        @if (fin_can('finance.settings.manage'))
            <x-fin.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'account-new')">New account</x-fin.btn>
        @endif
        @if (fin_can('finance.prepare'))
            <x-fin.btn icon="plus" :href="route('fin.ledger.journals.create')">Create journal</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Posted entries" :value="number_format($posted)" hint="Balanced double-entry journals" />
        <x-fin.kpi label="Open periods" :value="$openPeriods" hint="Months that accept postings" />
        <x-fin.kpi label="Pending / alerts" :value="$pending.' journal(s) awaiting approval'" :tone="$pending ? 'warn' : 'default'" :href="route('fin.ledger.index', ['tab' => 'journals', 'status' => 'pending_approval'])" />
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['trial' => 'Trial balance', 'chart' => 'Account hierarchy', 'journals' => 'Journal entries', 'periods' => 'Fiscal periods', 'rules' => 'Posting rules']" />
    </div>

    @if ($tab === 'trial')
        <x-fin.card :title="'Trial balance as at '.fin_date($asOf)" :subtitle="$tb['debit'] == $tb['credit'] ? 'Debits equal credits.' : 'OUT OF BALANCE: investigate immediately.'" flush>
            <x-slot:actions>
                <form method="GET" class="flex items-center gap-2"><input type="date" name="as_of" value="{{ $asOf }}" class="rounded-lg border-gray-300 text-sm" aria-label="As at"><x-fin.btn variant="secondary" size="sm">Go</x-fin.btn></form>
                @if (fin_can('finance.reports.export'))<x-fin.btn variant="secondary" size="sm" icon="download" :href="route('fin.reports.export', ['trial-balance', 'csv', 'to' => $asOf])">CSV</x-fin.btn>@endif
            </x-slot:actions>
            @if (! $tb['rows'])
                <x-fin.empty title="No postings yet" icon="book">Balances appear once documents are approved and posted.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Code</th><th>Account</th><th>Type</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
                        <tbody>
                        @foreach ($tb['rows'] as $r)
                            <tr><td class="text-gray-500">{{ $r['account']->code }}</td><td><a class="fin-link" href="{{ route('fin.ledger.accounts.show', $r['account']) }}">{{ $r['account']->name }}</a></td><td>{{ \App\Finance\Models\GlAccount::TYPES[$r['account']->type] }}</td><td class="num">{{ $r['debit'] ? fin_amount($r['debit']) : '' }}</td><td class="num">{{ $r['credit'] ? fin_amount($r['credit']) : '' }}</td></tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="3">Totals</td><td class="num">{{ fin_amount($tb['debit']) }}</td><td class="num">{{ fin_amount($tb['credit']) }}</td></tr></tfoot>
                    </table>
                </div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'chart')
        <x-fin.card flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Code</th><th>Account</th><th>Type</th><th>Posting rule</th><th>Status</th><th class="num">Balance</th></tr></thead>
                    <tbody>
                    @foreach ($accounts as $a)
                        @php $bal = $balances[$a->id] ?? 0; $shown = $a->isDebitNormal() ? $bal : -$bal; @endphp
                        <tr class="{{ $a->is_postable ? '' : 'bg-gray-50 font-semibold' }}">
                            <td class="text-gray-500">{{ $a->code }}</td>
                            <td class="{{ $a->parent_id ? 'pl-8' : '' }}">@if ($a->is_postable)<a class="fin-link" href="{{ route('fin.ledger.accounts.show', $a) }}">{{ $a->name }}</a>@else{{ $a->name }}@endif</td>
                            <td>{{ \App\Finance\Models\GlAccount::TYPES[$a->type] }}</td>
                            <td class="text-xs text-gray-500">{{ $a->system_key ? (\App\Finance\Support\Accounts::SYSTEM[$a->system_key] ?? $a->system_key) : '' }}</td>
                            <td><x-fin.badge :status="$a->is_active ? 'active' : 'inactive'" /></td>
                            <td class="num">{{ $a->is_postable ? fin_amount($shown) : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-fin.card>
    @elseif ($tab === 'journals')
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="journals">
                <input name="q" value="{{ request('q') }}" placeholder="Number, memo, reference" class="rounded-lg border-gray-300 text-sm sm:w-56" aria-label="Search">
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="">All statuses</option>@foreach (['posted' => 'Posted', 'pending_approval' => 'Awaiting approval', 'reversed' => 'Reversed', 'draft' => 'Draft', 'rejected' => 'Rejected'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
                <select name="source" class="rounded-lg border-gray-300 text-sm" aria-label="Source"><option value="">All sources</option>@foreach (['manual' => 'Manual', 'invoice' => 'Invoices', 'invoice_payment' => 'Collections', 'bill' => 'Bills', 'bill_payment' => 'Supplier payments', 'expense' => 'Expenses', 'payroll' => 'Payroll', 'capital' => 'Capital', 'transfer' => 'Transfers', 'reversal' => 'Reversals', 'main_payment' => 'Main-site sales'] as $k => $v)<option value="{{ $k }}" @selected(request('source') === $k)>{{ $v }}</option>@endforeach</select>
                <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
                <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
            </form>
            @if ($journals->isEmpty())
                <x-fin.empty title="No journal entries" icon="book" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Entry</th><th>Memo</th><th>Source</th><th>By</th><th>Status</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($journals as $j)
                            <tr><td>{{ fin_date($j->entry_date) }}</td><td><a class="fin-link" href="{{ route('fin.ledger.journals.show', $j) }}">{{ $j->number }}</a></td><td class="max-w-sm truncate">{{ $j->memo }}</td><td>{{ $j->sourceLabel() }}</td><td>{{ $j->creator?->name ?? 'System' }}</td><td><x-fin.badge :status="$j->status" /></td><td class="num">{{ fin_amount($j->total) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $journals->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'periods')
        <x-fin.card :title="'Fiscal year '.$year" subtitle="Closed periods reject new postings. Reopening needs a reason and is logged." flush>
            <x-slot:actions>
                <form method="GET" class="flex items-center gap-2"><input type="hidden" name="tab" value="periods"><input type="number" name="year" value="{{ $year }}" class="w-24 rounded-lg border-gray-300 text-sm" aria-label="Year"><x-fin.btn variant="secondary" size="sm">Show</x-fin.btn></form>
                @if (fin_can('finance.period.close'))
                    <form method="POST" action="{{ route('fin.ledger.periods.year') }}">@csrf<input type="hidden" name="year" value="{{ $year }}"><x-fin.btn variant="secondary" size="sm" icon="calendar">Create periods</x-fin.btn></form>
                    <form method="POST" action="{{ route('fin.ledger.year-end') }}" data-confirm="Post the year-end closing entry for FY{{ $year }}? Close all its periods afterwards.">@csrf<input type="hidden" name="year" value="{{ $year }}"><x-fin.btn variant="secondary" size="sm" icon="lock">Year-end close</x-fin.btn></form>
                @endif
            </x-slot:actions>
            @if ($periods->isEmpty())
                <x-fin.empty title="No periods for this year" icon="calendar">Periods are created automatically when the first posting arrives, or with “Create periods”.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Period</th><th>From</th><th>To</th><th>Status</th><th>Closed by</th><th>Note</th>@if (fin_can('finance.period.close'))<th></th>@endif</tr></thead>
                        <tbody>
                        @foreach ($periods as $p)
                            <tr>
                                <td class="font-medium">{{ $p->name }}</td><td>{{ fin_date($p->starts_on) }}</td><td>{{ fin_date($p->ends_on) }}</td>
                                <td><x-fin.badge :status="$p->status" /></td>
                                <td>{{ $p->closer?->name ?? '—' }}{{ $p->closed_at ? ' · '.$p->closed_at->format('d M Y') : '' }}</td>
                                <td class="max-w-xs truncate text-xs text-gray-500">{{ $p->close_note }}</td>
                                @if (fin_can('finance.period.close'))
                                    <td class="text-right">
                                        @if ($p->isOpen())
                                            <form method="POST" action="{{ route('fin.ledger.periods.close', $p) }}" data-confirm="Close {{ $p->name }}? Postings dated in it will be blocked.">@csrf<x-fin.btn variant="secondary" size="sm" icon="lock">Close</x-fin.btn></form>
                                        @else
                                            <button type="button" class="fin-link text-xs" x-data x-on:click="$dispatch('open-modal', 'reopen-{{ $p->id }}')">Reopen</button>
                                            <x-fin.modal name="reopen-{{ $p->id }}" title="Reopen {{ $p->name }}">
                                                <form method="POST" action="{{ route('fin.ledger.periods.reopen', $p) }}" class="space-y-4 text-left">@csrf<x-fin.field label="Reason" name="reason" type="textarea" required /><div class="flex justify-end"><x-fin.btn variant="danger">Reopen period</x-fin.btn></div></form>
                                            </x-fin.modal>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>
    @else
        <x-fin.card title="Posting rules" subtitle="Which accounts each business event posts to. Rename or renumber accounts freely; the rule follows the account." flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Rule</th><th>Account</th></tr></thead>
                    <tbody>
                    @foreach (\App\Finance\Support\Accounts::SYSTEM as $key => $label)
                        <tr><td>{{ $label }}<span class="block text-xs text-gray-400">{{ $key }}</span></td><td>@if (isset($rules[$key]))<a class="fin-link" href="{{ route('fin.ledger.accounts.show', $rules[$key]) }}">{{ $rules[$key]->label() }}</a>@else<x-fin.badge status="danger" label="Missing" />@endif</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-100 p-5 text-xs leading-5 text-gray-600">
                <p class="font-semibold text-gray-900">Events</p>
                <p>Invoice issued: Dr receivables / Cr revenue, Cr VAT output · Collection: Dr money account / Cr receivables · Bill approved: Dr expense, Dr VAT input / Cr payables, Cr withholding · Bill paid: Dr payables / Cr money account · Expense paid: Dr expense / Cr money account · Staff claim: Dr expense / Cr claims payable · Payroll approved: Dr salaries + employer contributions / Cr PAYE, NSSF, SDL, WCF, deductions, net salaries · Payout: Dr net salaries / Cr money account · Capital: Dr money account / Cr owner capital or loans · Withdrawal: Dr withdrawals / Cr money account.</p>
            </div>
        </x-fin.card>
    @endif

    @if (fin_can('finance.settings.manage'))
        <x-fin.modal name="account-new" title="New ledger account" :show="$errors->has('code')">
            <form method="POST" action="{{ route('fin.ledger.accounts.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Code" name="code" required maxlength="20" placeholder="e.g. 6350" />
                    <x-fin.field label="Type" name="type" required :options="\App\Finance\Models\GlAccount::TYPES" />
                </div>
                <x-fin.field label="Name" name="name" required />
                <x-fin.field label="Parent (header)" name="parent_id" :options="$parents" blank="None" />
                <x-fin.field label="Special type" name="subtype" :options="['cost_of_sales' => 'Cost of sales', 'fixed_asset' => 'Fixed asset', 'tax' => 'Tax', 'payroll' => 'Payroll', 'contra' => 'Contra']" blank="Normal" />
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_postable" value="1" checked class="rounded border-gray-300 text-indigo-600"> Postable (uncheck for a header)</label>
                <div class="flex justify-end"><x-fin.btn>Create account</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
