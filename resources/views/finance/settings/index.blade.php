<x-fin.layout title="Audit trail & settings" module="settings">
    <x-fin.page-head no="17" title="Audit trail & settings" subtitle="Role permissions, period locks, currencies, integrations and the immutable activity log." >
        @if ($canManage && $tab === 'audit')
            <x-fin.btn variant="secondary" icon="shield" :href="route('fin.settings.index', ['tab' => 'audit', 'verify' => 1])">Verify integrity</x-fin.btn>
            <x-fin.btn variant="secondary" icon="download" :href="route('fin.settings.audit.export', request()->only(['from', 'to']))">Export</x-fin.btn>
        @endif
    </x-fin.page-head>

    <x-fin.tabs :active="$tab" :tabs="$canManage
        ? ['audit' => 'Audit trail', 'roles' => 'Role permissions', 'periods' => 'Period locks', 'currencies' => 'Exchange rates', 'integrations' => 'Integrations', 'company' => 'Company & accounting', 'legacy' => 'Historic records']
        : ['audit' => 'Audit trail']" />

    @if ($tab === 'audit')
        @if ($brokenAt !== null)
            <div class="mb-5 rounded-xl border px-4 py-3 text-sm {{ $brokenAt === 0 ? 'border-gray-200 bg-gray-100 text-gray-900' : 'border-red-200 bg-red-50 text-red-800' }}">
                {{ $brokenAt === 0 ? 'Integrity check passed: every audit entry matches its hash and chain.' : 'Integrity check FAILED at entry #'.$brokenAt.'. The audit log was altered outside the application.' }}
            </div>
        @endif
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="audit">
                <input name="q" value="{{ request('q') }}" placeholder="Search summary or user" class="rounded-lg border-gray-300 text-sm sm:w-56" aria-label="Search">
                <select name="event" class="rounded-lg border-gray-300 text-sm" aria-label="Event"><option value="">All events</option>@foreach ($eventGroups as $k => $v)<option value="{{ $k }}" @selected(request('event') === $k)>{{ $v }}</option>@endforeach</select>
                <input type="date" name="from" value="{{ request('from') }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
                <input type="date" name="to" value="{{ request('to') }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
            </form>
            @if ($logs->isEmpty())
                <x-fin.empty title="No activity yet" icon="clock" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Time</th><th>User</th><th>Event</th><th>What happened</th><th>IP</th></tr></thead>
                        <tbody>
                        @foreach ($logs as $l)
                            <tr>
                                <td class="text-xs">{{ $l->created_at?->format('d M Y H:i:s') }}</td>
                                <td>{{ $l->user_name }}</td>
                                <td><code class="text-xs text-gray-600">{{ $l->event }}</code></td>
                                <td class="max-w-lg whitespace-normal">{{ $l->summary }}</td>
                                <td class="text-xs text-gray-500">{{ $l->ip_address }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $logs->links() }}</div>
            @endif
        </x-fin.card>
        <p class="mt-3 text-xs text-gray-500">Entries cannot be edited or deleted from the application. Each one carries a SHA-256 hash chained to the previous entry, so any change made directly in the database is detected by “Verify integrity”.</p>
    @elseif ($tab === 'roles')
        <x-fin.card title="Finance roles" subtitle="Roles add finance.* keys to users.permissions (the same column the main site uses). Super admins have everything." flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4"><input type="hidden" name="tab" value="roles"><input name="q" value="{{ request('q') }}" placeholder="Name or email" class="rounded-lg border-gray-300 text-sm sm:w-64" aria-label="Search users"><x-fin.btn variant="secondary" icon="search">Search</x-fin.btn></form>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>User</th><th>Main-site role</th><th>Finance role</th><th>Passcode</th><th>Change to</th></tr></thead>
                    <tbody>
                    @foreach ($users as $u)
                        <tr>
                            <td>{{ $u->name }}<span class="block text-xs text-gray-500">{{ $u->email }}</span></td>
                            <td>{{ $u->role ?? ($u->is_admin ? 'admin' : 'user') }}</td>
                            <td><x-fin.badge :status="$u->hasFinanceAccess() ? 'active' : 'inactive'" :label="$u->financeRoleLabel()" /></td>
                            <td>@if ($u->hasFinanceAccess())@php $has = (bool) \App\Finance\Support\FinanceSettings::get(\App\Finance\Http\Controllers\PasscodeController::keyFor($u)); @endphp<span class="text-xs {{ $has ? 'text-gray-700' : 'text-gray-700' }}">{{ $has ? 'Set' : 'Not set yet' }}</span>@if ($has && $u->id !== auth()->id() && auth()->user()->isSuperAdmin())<form method="POST" action="{{ route('fin.passcode.reset', $u) }}" class="mt-1" data-confirm="Clear {{ $u->name }}'s passcode? They will choose a new one at next entry.">@csrf<button class="text-xs text-gray-500 hover:text-red-600">Reset</button></form>@endif@else<span class="text-xs text-gray-400">Not needed</span>@endif</td>
                            <td>
                                @if ($u->isSuperAdmin())
                                    <span class="text-xs text-gray-400">Managed on the main site</span>
                                @elseif ($u->id === auth()->id())
                                    <span class="text-xs text-gray-400">Your own account</span>
                                @else
                                    <form method="POST" action="{{ route('fin.settings.users.role', $u) }}" class="flex items-center gap-2">
                                        @csrf @method('PUT')
                                        <select name="role" class="rounded-lg border-gray-300 text-xs" aria-label="Finance role for {{ $u->name }}">
                                            <option value="none">No finance access</option>
                                            @foreach (config('finance.roles') as $k => $r)<option value="{{ $k }}" @selected($u->financeRole() === $k)>{{ $r['label'] }}</option>@endforeach
                                        </select>
                                        <x-fin.btn size="sm" variant="secondary">Save</x-fin.btn>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-100 px-5 py-3">{{ $users->links() }}</div>
        </x-fin.card>
        <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach (config('finance.roles') as $r)
                <x-fin.card :title="$r['label']"><p class="text-sm text-gray-600">{{ $r['description'] }}</p><p class="mt-3 text-xs text-gray-400">{{ implode(', ', $r['permissions']) }}</p></x-fin.card>
            @endforeach
        </div>
    @elseif ($tab === 'periods')
        <x-fin.card title="Period locks" subtitle="Close months once reconciled and reviewed. Managed in Chart of Accounts & General Ledger → Fiscal periods.">
            <ul class="space-y-2 text-sm">
                @forelse ($periods as $p)
                    <li class="flex items-center justify-between"><span>{{ $p->name }}</span><span class="text-xs text-gray-500">closed {{ $p->closed_at?->format('d M Y') }}</span></li>
                @empty
                    <li class="text-gray-500">No closed periods yet.</li>
                @endforelse
            </ul>
            <div class="mt-4"><x-fin.btn variant="secondary" icon="calendar" :href="route('fin.ledger.index', ['tab' => 'periods'])">Manage fiscal periods</x-fin.btn></div>
        </x-fin.card>
    @elseif ($tab === 'currencies')
        <x-fin.card title="Exchange rates" :subtitle="$manualRates ? 'Set by hand. The system converts with these rates.' : 'Still taken from the internet. Save your own rates and the system will use only those.'" class="mb-5">
            <form method="POST" action="{{ route('fin.settings.rates') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:items-end">
                @csrf @method('PUT')
                <x-fin.field label="TZS for 1 US dollar" name="usd" type="number" step="0.01" required :value="round(1 / $rates['USD'], 2)" />
                <x-fin.field label="TZS for 1 Chinese yuan" name="cny" type="number" step="0.01" required :value="round(1 / $rates['CNY'], 2)" />
                <x-fin.btn>Save rates</x-fin.btn>
            </form>
        </x-fin.card>
        <x-fin.card title="Currencies" subtitle="All postings are in the base currency. Rates convert foreign-currency documents and reports." flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Code</th><th>Name</th><th class="num">Rate to {{ $settings['base_currency'] }}</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($currencies as $c)
                        <tr>
                            <td class="font-medium">{{ $c->code }}</td><td>{{ $c->name }}{{ $c->is_base ? ' (base)' : '' }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($c->rate_to_base, 6), '0'), '.') }}</td>
                            <td><x-fin.badge :status="$c->is_active ? 'active' : 'inactive'" /></td>
                            <td class="text-right">@unless ($c->is_base)
                                <form method="POST" action="{{ route('fin.settings.currencies.update', $c) }}" class="flex items-center justify-end gap-2">@csrf @method('PUT')<input type="number" step="0.000001" min="0" name="rate_to_base" value="{{ $c->rate_to_base }}" class="w-28 rounded-lg border-gray-300 text-right text-xs" aria-label="Rate"><label class="flex items-center gap-1 text-xs"><input type="checkbox" name="is_active" value="1" @checked($c->is_active) class="rounded border-gray-300 text-indigo-600">Active</label><x-fin.btn size="sm" variant="secondary">Save</x-fin.btn></form>
                            @endunless</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <form method="POST" action="{{ route('fin.settings.currencies.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">
                @csrf
                <x-fin.field label="Code" name="code" required maxlength="3" placeholder="KES" />
                <x-fin.field label="Name" name="name" required />
                <x-fin.field label="Rate to TZS" name="rate_to_base" type="number" step="0.000001" required />
                <x-fin.btn variant="secondary" icon="plus">Add currency</x-fin.btn>
            </form>
        </x-fin.card>
    @elseif ($tab === 'integrations')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ([
                ['HR system', 'Ready (API)', 'indigo', 'Sends HR-approved payroll runs to POST /api/finance/v1/payroll-runs with an HR key. Until connected, upload the HR export on the Payroll page.'],
                ['Digital Marketing', 'Ready (API)', 'indigo', 'Sends campaign budget requests and vendor bills to /api/finance/v1/budget-requests and /vendor-bills.'],
                ['Main site sales', 'Local copy', 'emerald', 'Reads approved payments from the main-site payments/orders tables and imports them as paid invoices (Sales → Import).'],
                ['Bank feeds', 'Not connected', 'gray', 'Needs bank API agreements (blueprint p.23 rule 07). Statements are imported as CSV for now.'],
                ['Mobile money (M-Pesa, Tigo Pesa, Airtel)', 'Not connected', 'gray', 'Provider/API feasibility review pending. Use statement CSV exports.'],
                ['Email / SMS', 'Disabled locally', 'gray', 'Reminders and “sent” are logged only; nothing leaves this computer.'],
            ] as [$name, $state, $tone, $text])
                <x-fin.card>
                    <div class="flex items-start justify-between gap-2"><p class="text-sm font-semibold text-gray-900">{{ $name }}</p><x-fin.badge :status="['indigo' => 'issued', 'emerald' => 'active', 'gray' => 'inactive'][$tone]" :label="$state" /></div>
                    <p class="mt-2 text-xs leading-5 text-gray-600">{{ $text }}</p>
                </x-fin.card>
            @endforeach
        </div>
        <x-fin.card title="API keys" subtitle="Only a hash is stored. Send as header X-Finance-Key." class="mt-6" flush>
            @if ($keys->isEmpty())
                <x-fin.empty title="No keys yet" icon="key" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>System</th><th>Label</th><th>Key</th><th>Scopes</th><th>Last used</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        @foreach ($keys as $k)
                            <tr><td>{{ $k->system === 'hr' ? 'HR' : 'Digital Marketing' }}</td><td>{{ $k->label }}</td><td><code class="text-xs">{{ $k->key_prefix }}…</code></td><td class="text-xs">{{ implode(', ', $k->scopes) }}</td><td class="text-xs">{{ $k->last_used_at?->diffForHumans() ?? 'Never' }}</td><td><x-fin.badge :status="$k->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-right">@if ($k->is_active)<form method="POST" action="{{ route('fin.settings.keys.revoke', $k) }}" data-confirm="Revoke this key? The other system stops working until given a new key.">@csrf @method('DELETE')<button class="text-xs font-medium text-red-600 hover:text-red-800">Revoke</button></form>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <form method="POST" action="{{ route('fin.settings.keys.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-3 sm:items-end">
                @csrf
                <x-fin.field label="System" name="system" required :options="['hr' => 'HR system', 'digital_marketing' => 'Digital Marketing']" />
                <x-fin.field label="Label" name="label" required placeholder="e.g. HR local test" />
                <x-fin.btn variant="secondary" icon="key">Create key</x-fin.btn>
            </form>
        </x-fin.card>
    @elseif ($tab === 'company')
        <x-fin.card title="Company & accounting" subtitle="Confirm accounting basis, fiscal year and statutory due days with the Head of Finance before go-live (blueprint p.23 rule 03).">
            <form method="POST" action="{{ route('fin.settings.company') }}" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                @csrf @method('PUT')
                <x-fin.field label="Company name" name="company_name" required :value="$settings['company_name']" />
                <x-fin.field label="Address" name="company_address" :value="$settings['company_address']" />
                <x-fin.field label="TIN" name="company_tin" :value="$settings['company_tin']" />
                <x-fin.field label="VRN" name="company_vrn" :value="$settings['company_vrn']" />
                <x-fin.field label="Accounting basis" name="accounting_basis" required :options="['accrual' => 'Accrual', 'cash' => 'Cash']" :value="$settings['accounting_basis']" />
                <x-fin.field label="Fiscal year starts" name="fiscal_year_start_month" required :options="collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all()" :value="$settings['fiscal_year_start_month']" hint="Locked once fiscal periods exist." />
                <x-fin.field label="Escalate approvals after (days)" name="escalation_days" type="number" step="1" min="1" required :value="$settings['escalation_days']" />
                <x-fin.field label="Invoice footer" name="invoice_terms" :value="$settings['invoice_terms']" />
                @foreach (['paye' => 'PAYE', 'sdl' => 'SDL', 'nssf' => 'NSSF', 'wcf' => 'WCF'] as $k => $l)
                    <x-fin.field :label="$l.' due day (next month, or last)'" :name="'statutory_due_day_'.$k" :value="$settings['statutory_due_day_'.$k] ?? (in_array($k, ['paye', 'sdl']) ? '7' : 'last')" />
                @endforeach
                <div class="sm:col-span-2 flex justify-end"><x-fin.btn>Save settings</x-fin.btn></div>
            </form>
        </x-fin.card>
    @else
        <p class="mb-4 text-sm text-gray-600">Records created by the current main-site Finance screens before this ledger existed. Post each one once to bring opening history into the ledger. Original IDs are kept.</p>
        <div class="space-y-6">
            <x-fin.card title="Money accounts not linked to the ledger" flush>
                @forelse ($legacy['money_accounts'] as $a)
                    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span>{{ $a->name }} · opening {{ fin_money($a->opening_balance) }}</span><form method="POST" action="{{ route('fin.money.link', $a) }}">@csrf<x-fin.btn size="sm" variant="secondary" icon="link">Link</x-fin.btn></form></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">All money accounts are linked.</p>
                @endforelse
            </x-fin.card>
            <x-fin.card title="Historic capital entries" flush>
                @forelse ($legacy['capital'] as $c)
                    <form method="POST" action="{{ route('fin.settings.legacy.capital', $c) }}" class="flex flex-col gap-2 border-b border-gray-100 px-5 py-3 text-sm last:border-0 sm:flex-row sm:items-center">
                        @csrf
                        <span class="flex-1">#{{ $c->id }} · {{ $c->label }} · {{ $c->is_loan ? 'Loan' : 'Contribution' }} · {{ fin_date($c->received_at ?? $c->created_at) }}</span>
                        <span class="font-semibold tabular-nums">{{ fin_money($c->amount) }}</span>
                        <select name="money_account_id" required class="rounded-lg border-gray-300 text-xs" aria-label="Money account"><option value="">Received into…</option>@foreach ($moneyOptions as $id => $n)<option value="{{ $id }}" @selected($c->money_account_id === $id)>{{ $n }}</option>@endforeach</select>
                        <x-fin.btn size="sm" variant="secondary" data-confirm="Post this historic entry to the ledger?">Post</x-fin.btn>
                    </form>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No historic capital entries waiting.</p>
                @endforelse
            </x-fin.card>
            <x-fin.card title="Historic expenses" flush>
                @forelse ($legacy['expenses'] as $e)
                    <form method="POST" action="{{ route('fin.settings.legacy.expense', $e) }}" class="flex flex-col gap-2 border-b border-gray-100 px-5 py-3 text-sm last:border-0 sm:flex-row sm:items-center">
                        @csrf
                        <span class="flex-1">#{{ $e->id }} · {{ $e->label }} · {{ $e->category ?? 'No category' }} · {{ fin_date($e->spent_at) }}</span>
                        <span class="font-semibold tabular-nums">{{ fin_money($e->amount) }}</span>
                        <select name="expense_category_id" class="rounded-lg border-gray-300 text-xs" aria-label="Category"><option value="">Match by name / General</option>@foreach ($categories as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                        <select name="money_account_id" required class="rounded-lg border-gray-300 text-xs" aria-label="Money account"><option value="">Paid from…</option>@foreach ($moneyOptions as $id => $n)<option value="{{ $id }}" @selected($e->money_account_id === $id)>{{ $n }}</option>@endforeach</select>
                        <x-fin.btn size="sm" variant="secondary" data-confirm="Post this historic expense?">Post</x-fin.btn>
                    </form>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No historic expenses waiting.</p>
                @endforelse
            </x-fin.card>
        </div>
    @endif
</x-fin.layout>
