<x-fin.layout title="Expenses" module="expenses">
    <x-fin.page-head no="08" title="Expenses" subtitle="Operating costs and staff reimbursements: categories, claims, receipts, cost centres and recurring costs.">
        @if (fin_can('finance.prepare'))
            @if ($dueRecurring)
                <form method="POST" action="{{ route('fin.expenses.recurring.generate') }}">@csrf<x-fin.btn variant="secondary" icon="refresh">Generate {{ $dueRecurring }} due</x-fin.btn></form>
            @endif
            <x-fin.btn icon="plus" :href="route('fin.expenses.create')">Submit expense / claim</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="This month" :value="fin_money($monthTotal)" hint="Approved and paid expenses incl. VAT" />
        <x-fin.kpi label="Staff claims open" :value="$pendingClaims" hint="Awaiting approval or reimbursement" :href="route('fin.expenses.index', ['tab' => 'claims'])" />
        <x-fin.kpi label="Pending / alerts" :value="$pending.' awaiting approval'" :hint="$dueRecurring ? $dueRecurring.' recurring expense(s) due' : 'Receipts are verified by a second person'" :tone="$pending || $dueRecurring ? 'warn' : 'default'" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-fin.card title="Expenses by category" subtitle="This year, approved and paid">
            <x-fin.chart type="doughnut" height="h-56" :labels="array_keys($byCategory)" :datasets="[['label' => 'Spent', 'data' => array_values($byCategory)]]" />
        </x-fin.card>
        <x-fin.card title="Monthly trend" subtitle="Last 6 months">
            <x-fin.chart type="bar" height="h-56" :labels="array_keys($trend)" :datasets="[['label' => 'Expenses', 'data' => array_values($trend), 'color' => '#64748b']]" />
        </x-fin.card>
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['all' => 'All expenses', 'claims' => 'Staff claims', 'receipts' => 'Receipts to verify', 'categories' => 'Expense categories', 'centres' => 'Cost centres', 'recurring' => 'Recurring']" />
    </div>

    @if (in_array($tab, ['all', 'claims', 'receipts']))
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input name="q" value="{{ request('q') }}" placeholder="Description, number, reference" class="rounded-lg border-gray-300 text-sm sm:w-56" aria-label="Search">
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach (['draft' => 'Draft', 'pending_approval' => 'Awaiting approval', 'approved' => 'Approved (to reimburse)', 'paid' => 'Paid', 'returned' => 'Returned', 'rejected' => 'Rejected', 'legacy' => 'Historic'] as $k => $v)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
                <select name="category" class="rounded-lg border-gray-300 text-sm" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected((string) request('category') === (string) $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                <select name="department" class="rounded-lg border-gray-300 text-sm" aria-label="Cost centre">
                    <option value="">All cost centres</option>
                    @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((string) request('department') === (string) $d->id)>{{ $d->name }}</option>@endforeach
                </select>
                <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
                <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
            </form>
            @if ($list->isEmpty())
                <x-fin.empty title="No expenses found" icon="receipt">Submit an expense paid from a company account, or a staff claim to be reimbursed.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Expense</th><th>Category</th><th>Cost centre</th><th>Paid by</th><th>Receipt</th><th>Status</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($list as $e)
                            <tr>
                                <td>{{ fin_date($e->spent_at) }}</td>
                                <td class="max-w-xs truncate"><a class="fin-link" href="{{ route('fin.expenses.show', $e) }}">{{ $e->label }}</a><span class="block text-xs text-gray-500">{{ $e->number ?? '#'.$e->id }}</span></td>
                                <td>{{ $e->expenseCategory?->name ?? $e->category ?? '—' }}</td>
                                <td>{{ $e->department?->name ?? '—' }}</td>
                                <td>{{ $e->payment_mode === 'claim' ? ($e->claimant?->name ?? 'Staff').' (claim)' : ($e->moneyAccount?->name ?? '—') }}</td>
                                <td>@if ($e->receipt_verified_at)<x-fin.badge status="approved" label="Verified" />@elseif ($e->hasReceipt())<x-fin.badge status="pending" label="Attached" />@else<span class="text-xs text-gray-400">None</span>@endif</td>
                                <td><x-fin.badge :status="$e->status" :label="$e->status === 'legacy' ? 'Historic' : ($e->status === 'approved' && $e->payment_mode === 'claim' ? 'To reimburse' : null)" /></td>
                                <td class="num font-medium">{{ fin_amount((float) $e->amount + (float) $e->tax_amount) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $list->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'categories')
        <x-fin.card flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Category</th><th>Posts to</th><th>Receipt required</th><th>Status</th>@if (fin_can('finance.prepare'))<th></th>@endif</tr></thead>
                    <tbody>
                    @foreach ($categories as $c)
                        <tr x-data="{ edit: false }">
                            <td>{{ $c->name }}</td><td>{{ $c->account?->label() }}</td><td>{{ $c->requires_receipt ? 'Yes' : 'No' }}</td><td><x-fin.badge :status="$c->is_active ? 'active' : 'inactive'" /></td>
                            @if (fin_can('finance.prepare'))
                                <td class="text-right">
                                    <button type="button" class="fin-link text-xs" @click="$dispatch('open-modal', 'cat-{{ $c->id }}')">Edit</button>
                                    <x-fin.modal name="cat-{{ $c->id }}" title="Edit category">
                                        <form method="POST" action="{{ route('fin.expenses.categories.update', $c) }}" class="space-y-4 text-left">
                                            @csrf @method('PUT')
                                            <x-fin.field label="Name" name="name" required :value="$c->name" />
                                            <x-fin.field label="Ledger account" name="gl_account_id" required :options="$accounts" :value="$c->gl_account_id" />
                                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="requires_receipt" value="1" @checked($c->requires_receipt) class="rounded border-gray-300 text-indigo-600"> Receipt required</label>
                                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($c->is_active) class="rounded border-gray-300 text-indigo-600"> Active</label>
                                            <div class="flex justify-end"><x-fin.btn>Save</x-fin.btn></div>
                                        </form>
                                    </x-fin.modal>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (fin_can('finance.prepare'))
                <form method="POST" action="{{ route('fin.expenses.categories.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">
                    @csrf
                    <x-fin.field label="New category" name="name" required />
                    <x-fin.field label="Posts to" name="gl_account_id" required :options="$accounts" blank="Choose…" />
                    <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="requires_receipt" value="1" checked class="rounded border-gray-300 text-indigo-600"> Receipt required</label>
                    <x-fin.btn variant="secondary" icon="plus">Add category</x-fin.btn>
                </form>
            @endif
        </x-fin.card>
    @elseif ($tab === 'centres')
        <x-fin.card subtitle="Cost centres are the shared finance_departments table (also used by HR)." flush>
            @if ($departments->isEmpty())
                <x-fin.empty title="No cost centres yet" icon="building" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Code</th><th>Cost centre</th><th>Status</th><th class="num">Spent this year</th></tr></thead>
                        <tbody>
                        @foreach ($departments as $d)
                            <tr><td class="text-gray-500">{{ $d->code ?? '—' }}</td><td>{{ $d->name }}</td><td><x-fin.badge :status="$d->status" /></td><td class="num">{{ fin_amount($deptSpend[$d->id] ?? 0) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if (fin_can('finance.prepare'))
                <form method="POST" action="{{ route('fin.expenses.departments.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">
                    @csrf
                    <x-fin.field label="Name" name="name" required />
                    <x-fin.field label="Code" name="code" maxlength="20" />
                    <x-fin.field label="Description" name="description" />
                    <x-fin.btn variant="secondary" icon="plus">Add cost centre</x-fin.btn>
                </form>
            @endif
        </x-fin.card>
    @else
        <x-fin.card flush>
            @if ($recurring->isEmpty())
                <x-fin.empty title="No recurring expenses" icon="refresh">Rent, internet, hosting and subscriptions can be set up once and generated when due.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Expense</th><th>Category</th><th>Frequency</th><th>Next due</th><th>From</th><th>Status</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($recurring as $r)
                            <tr><td>{{ $r->label }}</td><td>{{ $r->category?->name }}</td><td>{{ \App\Finance\Models\RecurringExpense::FREQUENCIES[$r->frequency] ?? $r->frequency }}</td><td class="{{ $r->isDue() ? 'font-medium text-amber-700' : '' }}">{{ fin_date($r->next_due_on) }}</td><td>{{ $r->moneyAccount?->name }}</td><td><x-fin.badge :status="$r->is_active ? 'active' : 'inactive'" /></td><td class="num">{{ fin_amount($r->amount) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if (fin_can('finance.prepare') && $moneyOptions)
                <form method="POST" action="{{ route('fin.expenses.recurring.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">
                    @csrf
                    <x-fin.field label="Description" name="label" required class="sm:col-span-2" />
                    <x-fin.field label="Category" name="expense_category_id" required :options="$categories->pluck('name', 'id')->all()" />
                    <x-fin.field label="Amount" name="amount" type="number" min="1" required />
                    <x-fin.field label="Frequency" name="frequency" required :options="\App\Finance\Models\RecurringExpense::FREQUENCIES" value="monthly" />
                    <x-fin.field label="Next due" name="next_due_on" type="date" required :value="today()->toDateString()" />
                    <x-fin.field label="Pay from" name="money_account_id" required :options="$moneyOptions" />
                    <x-fin.field label="Cost centre" name="finance_department_id" :options="$departments->pluck('name', 'id')->all()" blank="None" />
                    <x-fin.btn variant="secondary" icon="plus" class="sm:col-span-4 sm:justify-self-end">Add recurring expense</x-fin.btn>
                </form>
            @endif
        </x-fin.card>
    @endif
</x-fin.layout>
