<x-fin.layout title="Money accounts" module="money">
    <x-fin.page-head no="03" title="Money accounts" subtitle="Bank accounts, cash boxes, mobile money and internal transfers. Balances come from the ledger.">
        @if (fin_can('finance.prepare'))
            <x-fin.btn variant="secondary" icon="transfer" type="button" x-data x-on:click="$dispatch('open-modal', 'transfer')">Transfer funds</x-fin.btn>
            @if (fin_can('finance.reconcile'))
                <x-fin.btn variant="secondary" icon="upload" :href="route('fin.reconciliation.index', ['new' => 1])">Import statement</x-fin.btn>
            @endif
            <x-fin.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'account-new')">Create account</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Total balance" :value="fin_money($total)" :hint="$accounts->where('is_active', true)->count().' active account(s)'" />
        <x-fin.kpi label="This month" :value="'+'.fin_short($monthIn).' / -'.fin_short($monthOut)" hint="Money in / out, excluding internal transfers" />
        <x-fin.kpi label="Pending / alerts" :value="$pendingTransfers.' transfer(s)'" :hint="$unlinked ? $unlinked.' account(s) not linked to the ledger' : 'Awaiting approval'" :tone="$pendingTransfers || $unlinked ? 'warn' : 'default'" />
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['accounts' => 'Accounts & balances', 'transactions' => 'Transactions', 'transfers' => 'Internal transfers']" />
    </div>

    @if ($tab === 'accounts')
        @if ($accounts->isEmpty())
            <x-fin.card><x-fin.empty title="No money accounts yet" icon="wallet">Create the company’s bank, cash and mobile money accounts to start recording money in and out.</x-fin.empty></x-fin.card>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($accounts as $a)
                    <a href="{{ route('fin.money.show', $a) }}" class="block rounded-xl border border-gray-200 bg-white p-5 hover:border-indigo-300 {{ $a->is_active ? '' : 'opacity-60' }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-gray-900">{{ $a->name }}</p>
                                <p class="mt-0.5 text-xs text-gray-500">{{ $a->typeLabel() }}{{ $a->provider ? ' · '.$a->provider : '' }}{{ $a->number ? ' · '.$a->maskedNumber() : '' }}</p>
                            </div>
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-500"><x-fin.icon :name="$a->type === 'bank' ? 'building' : ($a->type === 'cash' ? 'banknotes' : 'wallet')" class="h-5 w-5" /></span>
                        </div>
                        <p class="mt-4 text-xl font-bold tabular-nums {{ $balances[$a->id] < 0 ? 'text-red-700' : 'text-gray-900' }}">{{ fin_money($balances[$a->id]) }}</p>
                        <div class="mt-2 flex items-center gap-2">
                            @if (! $a->gl_account_id)<x-fin.badge status="legacy" label="Not linked to ledger" />@endif
                            @if (! $a->is_active)<x-fin.badge status="inactive" />@endif
                        </div>
                    </a>
                @endforeach
            </div>
            <x-fin.card title="Balance history" subtitle="Month-end total across all accounts" class="mt-6">
                <x-fin.chart type="line" :labels="array_keys($history)" :datasets="[['label' => 'Total balance', 'data' => array_values($history), 'color' => '#4f46e5']]" />
            </x-fin.card>
        @endif
    @elseif ($tab === 'transactions')
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="transactions">
                <select name="account" class="rounded-lg border-gray-300 text-sm" aria-label="Account">
                    <option value="">All accounts</option>
                    @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected((string) request('account') === (string) $a->id)>{{ $a->name }}</option>@endforeach
                </select>
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
            </form>
            @if ($transactions->isEmpty())
                <x-fin.empty title="No transactions yet" icon="wallet" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Account</th><th>Description</th><th>Entry</th><th class="num">In</th><th class="num">Out</th></tr></thead>
                        <tbody>
                        @foreach ($transactions as $t)
                            <tr>
                                <td>{{ fin_date($t->entry->entry_date) }}</td>
                                <td>{{ $t->moneyAccount?->name ?? '—' }}</td>
                                <td class="max-w-xs truncate">{{ $t->entry->memo }}</td>
                                <td><a class="fin-link" href="{{ route('fin.ledger.journals.show', $t->entry) }}">{{ $t->entry->number }}</a></td>
                                <td class="num text-emerald-700">{{ (float) $t->debit ? fin_amount($t->debit) : '' }}</td>
                                <td class="num text-red-700">{{ (float) $t->credit ? fin_amount($t->credit) : '' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $transactions->links() }}</div>
            @endif
        </x-fin.card>
    @else
        <x-fin.card flush>
            @if ($transfers->isEmpty())
                <x-fin.empty title="No internal transfers" icon="transfer">Move money between accounts (e.g. M-Pesa to bank). Each transfer needs approval.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>From</th><th>To</th><th>Reference</th><th>By</th><th>Status</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($transfers as $t)
                            <tr>
                                <td>{{ fin_date($t->transferred_at) }}</td>
                                <td>{{ $t->from?->name }}</td>
                                <td>{{ $t->to?->name }}</td>
                                <td>{{ $t->reference ?? '—' }}</td>
                                <td>{{ $t->creator?->name ?? '—' }}</td>
                                <td>
                                    @if ($p = $t->pendingApproval())<a href="{{ route('fin.approvals.show', $p) }}"><x-fin.badge :status="$t->status" /></a>@else<x-fin.badge :status="$t->status" />@endif
                                </td>
                                <td class="num font-medium">{{ fin_amount($t->amount) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $transfers->links() }}</div>
            @endif
        </x-fin.card>
    @endif

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="account-new" title="Create money account" :show="$errors->has('name') || $errors->has('type')">
            <form method="POST" action="{{ route('fin.money.store') }}" class="space-y-4">
                @csrf
                <x-fin.field label="Account name" name="name" required maxlength="120" placeholder="e.g. CRDB Business Account" />
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Type" name="type" required :options="\App\Finance\Models\MoneyAccount::TYPES" />
                    <x-fin.field label="Provider" name="provider" maxlength="80" placeholder="CRDB, NMB, M-Pesa…" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Account / phone number" name="number" maxlength="120" />
                    <x-fin.field label="Branch" name="branch" maxlength="120" />
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Opening balance" name="opening_balance" type="number" min="0" value="0" />
                    <x-fin.field label="Opening date" name="opening_date" type="date" :value="today()->toDateString()" />
                </div>
                <p class="text-xs text-gray-500">The opening balance is posted against “Opening balance equity”. A ledger account is created automatically.</p>
                <div class="flex justify-end"><x-fin.btn>Create account</x-fin.btn></div>
            </form>
        </x-fin.modal>

        <x-fin.modal name="transfer" title="Transfer funds" :show="$errors->has('from_account_id') || $errors->has('to_account_id')">
            @if (count($moneyOptions) < 2)
                <p class="text-sm text-gray-600">You need at least two active, ledger-linked accounts to transfer money.</p>
            @else
                <form method="POST" action="{{ route('fin.money.transfer') }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <x-fin.field label="From" name="from_account_id" required :options="$moneyOptions" blank="Choose…" />
                        <x-fin.field label="To" name="to_account_id" required :options="$moneyOptions" blank="Choose…" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <x-fin.field label="Amount" name="amount" type="number" required min="1" />
                        <x-fin.field label="Date" name="transferred_at" type="date" required :value="today()->toDateString()" />
                    </div>
                    <x-fin.field label="Reference" name="reference" maxlength="120" />
                    <x-fin.field label="Notes" name="notes" type="textarea" />
                    <div class="flex justify-end"><x-fin.btn>Send for approval</x-fin.btn></div>
                </form>
            @endif
        </x-fin.modal>
    @endif
</x-fin.layout>
