<x-fin.layout title="Budgets & forecasts" module="budgets">
    <x-fin.page-head no="11" title="Budgets & forecasts" subtitle="Department budgets, actual vs budget, revisions, cash forecasts and budget requests from other systems.">
        @if (fin_can('finance.prepare'))
            <x-fin.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'budget-request')">Log budget request</x-fin.btn>
            <x-fin.btn icon="plus" :href="route('fin.budgets.create')">Create budget</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Budget vs actual (YTD)" :value="fin_short($variance['totals']['actual']).' / '.fin_short($variance['totals']['ytd_budget'])" :hint="$variance['budget'] ? 'Expenses spent vs budgeted to date, FY'.$year : 'No approved budget for FY'.$year" :tone="$variance['totals']['actual'] > $variance['totals']['ytd_budget'] && $variance['budget'] ? 'bad' : 'default'" />
        <x-fin.kpi label="Burn rate" :value="fin_money($burn['monthly']).'/mo'" :hint="$burn['runway_months'] !== null ? 'Cash covers about '.$burn['runway_months'].' months' : 'No spending in the last 3 months'" />
        <x-fin.kpi label="Pending / alerts" :value="$pending.' awaiting approval'" hint="Budgets, revisions and requests" :tone="$pending ? 'warn' : 'default'" />
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['variance' => 'Actual vs budget', 'budgets' => 'Department budgets', 'revisions' => 'Revisions', 'forecast' => 'Cash forecast', 'requests' => 'Budget requests']" />
    </div>

    @if ($tab === 'variance')
        <form method="GET" class="fin-filter">
            <select name="year" class="rounded-lg border-gray-300 text-sm" aria-label="Fiscal year">@foreach ($years as $y)<option value="{{ $y }}" @selected($y === $year)>FY {{ $y }}</option>@endforeach</select>
            <select name="department" class="rounded-lg border-gray-300 text-sm" aria-label="Department"><option value="">Company-wide budget</option>@foreach ($departments as $id => $n)<option value="{{ $id }}" @selected($department === $id)>{{ $n }}</option>@endforeach</select>
            <x-fin.btn variant="secondary" icon="filter">Show</x-fin.btn>
        </form>
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-fin.card title="Variance table" :subtitle="$variance['budget'] ? $variance['budget']->name.' v'.$variance['budget']->version.' · to fiscal month '.$variance['month'] : 'Actuals only: no approved budget for this selection'" class="xl:col-span-2" flush>
                @if (! $variance['rows'])
                    <x-fin.empty title="No budget or actuals yet" icon="pie">Create a budget and send it for approval to track variance.</x-fin.empty>
                @else
                    <div class="fin-scroll">
                        <table class="fin-table">
                            <thead><tr><th>Account</th><th class="num">Annual</th><th class="num">Budget to date</th><th class="num">Actual</th><th class="num">Variance</th><th>Used</th></tr></thead>
                            <tbody>
                            @foreach ($variance['rows'] as $r)
                                <tr>
                                    <td>{{ $r['account']->label() }}</td>
                                    <td class="num">{{ fin_amount($r['annual']) }}</td>
                                    <td class="num">{{ fin_amount($r['ytd_budget']) }}</td>
                                    <td class="num">{{ fin_amount($r['actual']) }}</td>
                                    <td class="num font-medium {{ $r['account']->type === 'expense' && $r['variance'] < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ fin_amount($r['variance']) }}</td>
                                    <td class="w-32">
                                        @if ($r['used_pct'] !== null)
                                            <div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $r['used_pct'] > 100 ? 'bg-red-500' : ($r['used_pct'] > 80 ? 'bg-amber-500' : 'bg-indigo-500') }}" style="width: {{ min(100, $r['used_pct']) }}%"></div></div><span class="text-xs tabular-nums text-gray-500">{{ $r['used_pct'] }}%</span></div>
                                        @else <span class="text-xs text-gray-400">Not budgeted</span> @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-fin.card>
            <x-fin.card title="Forecast" subtitle="Projected month-end cash">
                <x-fin.chart type="line" height="h-64" :labels="array_column($forecast['months'], 'month')" :datasets="[['label' => 'Projected cash', 'data' => array_column($forecast['months'], 'closing'), 'color' => '#4f46e5']]" />
                <p class="mt-3 text-xs text-gray-500">Starting cash {{ fin_money($forecast['opening']) }}. Built from open invoices, approved bills, recurring expenses and average net payroll.</p>
            </x-fin.card>
        </div>
    @elseif ($tab === 'forecast')
        <x-fin.card title="Cash forecast" :subtitle="'Starting cash '.fin_money($forecast['opening'])" flush>
            <div class="p-5"><x-fin.chart type="bar" height="h-64" :labels="array_column($forecast['months'], 'month')" :datasets="[
                ['label' => 'Expected in', 'data' => array_column($forecast['months'], 'inflow'), 'color' => '#10b981'],
                ['label' => 'Expected out', 'data' => array_column($forecast['months'], 'outflow'), 'color' => '#94a3b8'],
                ['label' => 'Closing cash', 'data' => array_column($forecast['months'], 'closing'), 'type' => 'line', 'color' => '#4f46e5'],
            ]" /></div>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Month</th><th class="num">Customer receipts</th><th class="num">Supplier bills</th><th class="num">Recurring</th><th class="num">Payroll (avg)</th><th class="num">Closing cash</th></tr></thead>
                    <tbody>
                    @foreach ($forecast['months'] as $m)
                        <tr><td>{{ $m['month'] }}</td><td class="num text-emerald-700">{{ fin_amount($m['inflow']) }}</td><td class="num">{{ fin_amount($m['bills']) }}</td><td class="num">{{ fin_amount($m['recurring']) }}</td><td class="num">{{ fin_amount($m['payroll']) }}</td><td class="num font-semibold {{ $m['closing'] < 0 ? 'text-red-700' : '' }}">{{ fin_amount($m['closing']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-fin.card>
    @else
        <x-fin.card flush>
            @if ($tab === 'requests')
                <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                    <input type="hidden" name="tab" value="requests">
                    <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="">All</option>@foreach (['pending_approval' => 'Awaiting approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'returned' => 'Returned'] as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
                    <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
                </form>
            @endif
            @if ($list->isEmpty())
                <x-fin.empty :title="$tab === 'requests' ? 'No budget requests' : 'Nothing here yet'" icon="pie">{{ $tab === 'requests' ? 'Digital Marketing sends campaign budget requests through the Finance API; they appear here for approval.' : '' }}</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        @if ($tab === 'budgets')
                            <thead><tr><th>Budget</th><th>FY</th><th>Department</th><th>Version</th><th>Prepared by</th><th>Status</th><th class="num">Total</th></tr></thead>
                            <tbody>@foreach ($list as $b)<tr><td><a class="fin-link" href="{{ route('fin.budgets.show', $b) }}">{{ $b->name }}</a></td><td>{{ $b->fiscal_year }}</td><td>{{ $b->department?->name ?? 'Company-wide' }}</td><td>v{{ $b->version }}</td><td>{{ $b->creator?->name }}</td><td><x-fin.badge :status="$b->status" /></td><td class="num">{{ fin_amount($b->total) }}</td></tr>@endforeach</tbody>
                        @elseif ($tab === 'revisions')
                            <thead><tr><th>Date</th><th>Budget</th><th>Account</th><th>Month</th><th>Reason</th><th>By</th><th>Status</th><th class="num">Change</th></tr></thead>
                            <tbody>@foreach ($list as $r)<tr><td>{{ $r->created_at->format('d M Y') }}</td><td><a class="fin-link" href="{{ route('fin.budgets.show', $r->budget) }}">{{ $r->budget->name }}</a></td><td>{{ $r->account?->name }}</td><td>{{ $r->month ?? 'Rest of year' }}</td><td class="max-w-xs truncate">{{ $r->reason }}</td><td>{{ $r->requester?->name }}</td><td><x-fin.badge :status="$r->status" /></td><td class="num {{ $r->change_amount < 0 ? 'text-red-700' : 'text-emerald-700' }}">{{ $r->change_amount > 0 ? '+' : '' }}{{ fin_amount($r->change_amount) }}</td></tr>@endforeach</tbody>
                        @else
                            <thead><tr><th>Request</th><th>From</th><th>Title</th><th>Needed by</th><th>Requested by</th><th>Status</th><th class="num">Amount</th></tr></thead>
                            <tbody>@foreach ($list as $r)<tr><td>{{ $r->number }}<span class="block text-xs text-gray-500">{{ $r->source_reference }}</span></td><td>{{ \App\Finance\Models\BudgetRequest::SYSTEMS[$r->source_system] ?? $r->source_system }}</td><td class="max-w-xs truncate">{{ $r->title }}</td><td>{{ fin_date($r->needed_by) }}</td><td>{{ $r->requested_by_name ?? '—' }}</td><td>@if ($p = $r->pendingApproval())<a href="{{ route('fin.approvals.show', $p) }}"><x-fin.badge :status="$r->status" /></a>@else<x-fin.badge :status="$r->status" />@endif</td><td class="num">{{ fin_amount($r->amount) }}</td></tr>@endforeach</tbody>
                        @endif
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $list->links() }}</div>
            @endif
        </x-fin.card>
    @endif

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="budget-request" title="Log a budget request" width="max-w-xl" :show="$errors->has('title')">
            <form method="POST" action="{{ route('fin.budgets.requests.store') }}" class="space-y-4">
                @csrf
                <p class="text-xs text-gray-500">Use this for requests received outside the API. Requests from the Digital Marketing system arrive automatically once integrated.</p>
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="From" name="source_system" required :options="\App\Finance\Models\BudgetRequest::SYSTEMS" />
                    <x-fin.field label="Their reference" name="source_reference" placeholder="e.g. CAMP-2026-014" />
                </div>
                <x-fin.field label="Title" name="title" required placeholder="e.g. Instagram ads for January intake" />
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Amount" name="amount" type="number" min="1" required />
                    <x-fin.field label="Needed by" name="needed_by" type="date" />
                    <x-fin.field label="Department" name="finance_department_id" :options="$departments" blank="None" />
                    <x-fin.field label="Expense account" name="gl_account_id" :options="$accounts" blank="Marketing (default)" />
                </div>
                <x-fin.field label="Requested by" name="requested_by_name" />
                <x-fin.field label="Purpose" name="purpose" type="textarea" />
                <div class="flex justify-end"><x-fin.btn>Send for approval</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
