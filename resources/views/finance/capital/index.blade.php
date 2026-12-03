<x-fin.layout title="Capital" module="capital">
    <x-fin.page-head no="02" title="Capital" subtitle="Owner contributions, capital withdrawals, loans, retained earnings and the capital ledger.">
        @if (fin_can('finance.prepare'))
            <x-fin.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'capital-new')">Record capital transaction</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Net owner capital" :value="fin_money($ownerCapital - $drawings)" :hint="'Contributed '.fin_short($ownerCapital).' · withdrawn '.fin_short($drawings)" />
        <x-fin.kpi label="This month" :value="fin_money($thisMonth)" hint="Posted capital movements this month" />
        <x-fin.kpi label="Pending / alerts" :value="$pending.' pending'" :hint="$legacy ? $legacy.' historic entr'.($legacy === 1 ? 'y' : 'ies').' not yet in the ledger' : 'Loans outstanding '.fin_short($loans)" :tone="$pending || $legacy ? 'warn' : 'default'" :href="$pending ? route('fin.approvals.index') : null" />
    </div>

    @if ($creditRows->isNotEmpty())
        <x-fin.card title="Director credit by control number" subtitle="Director money is a loan (credit), not owner capital. It is repaid before profit is shared."
            class="mt-6" flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead>
                        <tr>
                            <th>Director / lender</th>
                            <th>Control number</th>
                            <th class="num">Credit</th>
                            <th class="num">Repaid</th>
                            <th class="num">Outstanding</th>
                            <th class="num">Entries</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach ($creditRows as $row)
                        <tr>
                            <td class="font-medium text-gray-900">{{ $row['director'] }}</td>
                            <td>{{ $row['control_number'] ?? '-' }}</td>
                            <td class="num">{{ fin_amount($row['credit']) }}</td>
                            <td class="num">{{ fin_amount($row['repaid']) }}</td>
                            <td class="num font-medium {{ $row['outstanding'] > 0 ? '' : 'text-gray-400' }}">{{ fin_amount($row['outstanding']) }}</td>
                            <td class="num">
                                <a class="fin-link" href="{{ route('fin.capital.index', ['tab' => 'loans', 'q' => $row['search']]) }}">{{ $row['entries'] }}</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </x-fin.card>
    @endif

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['all' => 'All movements', 'contributions' => 'Owner contributions', 'withdrawals' => 'Capital withdrawals', 'loans' => 'Loans', 'retained' => 'Retained earnings', 'ledger' => 'Capital ledger']" />
    </div>

    @if ($tab === 'retained')
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-fin.card title="Retained earnings">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Retained earnings (closed years)</dt><dd class="font-medium tabular-nums">{{ fin_money($retained) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Current year earnings (from P&L)</dt><dd class="font-medium tabular-nums {{ $currentEarnings < 0 ? 'text-red-700' : '' }}">{{ fin_money($currentEarnings) }}</dd></div>
                    <div class="flex justify-between border-t border-gray-100 pt-3 text-base font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ fin_money($retained + $currentEarnings) }}</dd></div>
                </dl>
                <p class="mt-4 text-xs text-gray-500">Earnings are calculated from the ledger. At year end the Head of Finance closes the year in Chart of Accounts → Fiscal periods, which moves profit or loss into retained earnings.</p>
            </x-fin.card>
            <x-fin.card title="Equity summary">
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Owner capital contributed</dt><dd class="tabular-nums">{{ fin_money($ownerCapital) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Less withdrawals</dt><dd class="tabular-nums">-{{ fin_amount($drawings) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Retained + current earnings</dt><dd class="tabular-nums">{{ fin_money($retained + $currentEarnings) }}</dd></div>
                    <div class="flex justify-between border-t border-gray-100 pt-3 font-semibold"><dt>Owner's equity</dt><dd class="tabular-nums">{{ fin_money($ownerCapital - $drawings + $retained + $currentEarnings) }}</dd></div>
                    <div class="flex justify-between pt-2 text-gray-500"><dt>Loans payable (liability)</dt><dd class="tabular-nums">{{ fin_money($loans) }}</dd></div>
                </dl>
            </x-fin.card>
        </div>
    @elseif ($tab === 'ledger')
        <x-fin.card title="Capital ledger" subtitle="Posted lines on owner capital, withdrawals, loans and retained earnings" flush>
            @if ($ledgerLines->isEmpty())
                <x-fin.empty title="No posted capital lines yet" icon="book" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Entry</th><th>Account</th><th>Memo</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
                        <tbody>
                        @foreach ($ledgerLines as $l)
                            <tr>
                                <td>{{ fin_date($l->entry->entry_date) }}</td>
                                <td><a class="fin-link" href="{{ route('fin.ledger.journals.show', $l->entry) }}">{{ $l->entry->number }}</a></td>
                                <td>{{ $l->account->name }}</td>
                                <td class="max-w-xs truncate">{{ $l->entry->memo }}</td>
                                <td class="num">{{ (float) $l->debit ? fin_amount($l->debit) : '' }}</td>
                                <td class="num">{{ (float) $l->credit ? fin_amount($l->credit) : '' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $ledgerLines->links() }}</div>
            @endif
        </x-fin.card>
    @else
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <input name="q" value="{{ request('q') }}" placeholder="Search label, owner, reference" class="rounded-lg border-gray-300 text-sm sm:w-64" aria-label="Search">
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach (['pending_approval' => 'Awaiting approval', 'posted' => 'Posted', 'rejected' => 'Rejected', 'returned' => 'Returned', 'legacy' => 'Historic (not in ledger)'] as $k => $v)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>
                    @endforeach
                </select>
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
                @if (request('q') || request('status'))<a href="{{ route('fin.capital.index', ['tab' => $tab]) }}" class="fin-link text-sm">Clear</a>@endif
            </form>
            @if ($entries->isEmpty())
                <x-fin.empty title="No capital transactions" icon="banknotes">Record owner contributions, withdrawals or loans with supporting evidence.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Type</th><th>Description</th><th>Account</th><th>Status</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($entries as $e)
                            <tr>
                                <td>{{ fin_date($e->received_at ?? $e->created_at) }}</td>
                                <td>{{ $e->movementLabel() }}</td>
                                <td class="max-w-xs truncate"><a class="fin-link" href="{{ route('fin.capital.show', $e) }}">{{ $e->label }}</a><span class="block text-xs text-gray-500">{{ $e->owner_name ?? $e->source }}@if ($e->control_number) &middot; {{ $e->control_number }}@endif</span></td>
                                <td>{{ $e->moneyAccount?->name ?? '—' }}</td>
                                <td><x-fin.badge :status="$e->status" :label="$e->status === 'legacy' ? 'Historic' : null" /></td>
                                <td class="num font-medium {{ $e->movement_type === 'withdrawal' ? 'text-red-700' : '' }}">{{ $e->movement_type === 'withdrawal' ? '-' : '' }}{{ fin_amount($e->amount) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $entries->links() }}</div>
            @endif
        </x-fin.card>
    @endif

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="capital-new" title="Record capital transaction" :show="request()->boolean('new') || $errors->any()">
            @if (! $moneyOptions)
                <p class="text-sm text-gray-600">Create a money account first (Money Accounts → Create account).</p>
            @else
                <form method="POST" action="{{ route('fin.capital.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <x-fin.field label="Type" name="movement_type" required :options="['contribution' => 'Owner contribution', 'withdrawal' => 'Capital withdrawal', 'loan' => 'Loan received']" />
                    <x-fin.field label="Description" name="label" required maxlength="200" placeholder="e.g. Additional capital for servers" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-fin.field label="Amount (TZS)" name="amount" type="number" required min="1" />
                        <x-fin.field label="Date" name="received_at" type="date" :value="today()->toDateString()" required />
                    </div>
                    <x-fin.field label="Money account" name="money_account_id" required :options="$moneyOptions" blank="Choose…" />
                    <div class="grid grid-cols-2 gap-3">
                        <x-fin.field label="Owner / lender" name="owner_name" maxlength="150" />
                        <x-fin.field label="Control number" name="control_number" maxlength="40" hint="The director's deposit reference, e.g. 5001 for Dr. Musa." />
                        <x-fin.field label="Reference" name="reference" maxlength="120" />
                    </div>
                    <x-fin.field label="Notes" name="notes" type="textarea" />
                    <x-fin.field label="Evidence (bank slip, agreement)" name="evidence" type="file" />
                    <p class="text-xs text-gray-500">Goes to the Head of Finance for approval. It posts to the ledger only after approval.</p>
                    <div class="flex justify-end gap-2"><x-fin.btn>Save and send for approval</x-fin.btn></div>
                </form>
            @endif
        </x-fin.modal>
    @endif
</x-fin.layout>
