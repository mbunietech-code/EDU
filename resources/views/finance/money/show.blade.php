<x-fin.layout :title="$account->name" module="money" :crumbs="[$account->name => null]">
    <x-fin.page-head :title="$account->name" :subtitle="$account->typeLabel().($account->provider ? ' · '.$account->provider : '').($account->branch ? ' · '.$account->branch : '')">
        @if (fin_can('finance.prepare'))
            @if (! $account->gl_account_id)
                <form method="POST" action="{{ route('fin.money.link', $account) }}">@csrf<x-fin.btn icon="link">Link to ledger</x-fin.btn></form>
            @endif
            <x-fin.btn variant="secondary" icon="pencil" type="button" x-data x-on:click="$dispatch('open-modal', 'account-edit')">Edit</x-fin.btn>
            @if (fin_can('finance.reconcile') && $account->gl_account_id)
                <x-fin.btn variant="secondary" icon="upload" :href="route('fin.reconciliation.index', ['new' => 1, 'account' => $account->id])">Import statement</x-fin.btn>
            @endif
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Ledger balance" :value="fin_money($balance)" :tone="$balance < 0 ? 'bad' : 'default'" :hint="$account->gl_account_id ? 'Ledger account '.$account->glAccount?->code : 'Not linked to the ledger yet'" />
        <x-fin.kpi label="Account number" :value="$account->number ? e($account->number) : '—'" :hint="$account->currency ?? 'TZS'" />
        <x-fin.kpi label="Opening" :value="fin_money($account->opening_balance)" :hint="'on '.fin_date($account->opening_date)" />
    </div>

    @if ($history)
        <x-fin.card title="Balance history" subtitle="Month-end balance" class="mt-6">
            <x-fin.chart type="line" height="h-56" :labels="array_keys($history)" :datasets="[['label' => 'Balance', 'data' => array_values($history), 'color' => '#4f46e5']]" />
        </x-fin.card>
    @endif

    <x-fin.card title="Transactions" class="mt-6" flush>
        <form method="GET" class="fin-filter border-b border-gray-100 p-4">
            <input type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
            <input type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
            <select name="direction" class="rounded-lg border-gray-300 text-sm" aria-label="Direction">
                <option value="">In and out</option>
                <option value="in" @selected(request('direction') === 'in')>Money in</option>
                <option value="out" @selected(request('direction') === 'out')>Money out</option>
            </select>
            <input name="q" value="{{ request('q') }}" placeholder="Memo or reference" class="rounded-lg border-gray-300 text-sm" aria-label="Search">
            <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
        </form>
        @if (! $lines || $lines->isEmpty())
            <x-fin.empty title="No transactions in this period" icon="wallet" />
        @else
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Date</th><th>Entry</th><th>Description</th><th>Reference</th><th class="num">In</th><th class="num">Out</th></tr></thead>
                    <tbody>
                    @foreach ($lines as $l)
                        <tr>
                            <td>{{ fin_date($l->entry->entry_date) }}</td>
                            <td><a class="fin-link" href="{{ route('fin.ledger.journals.show', $l->entry) }}">{{ $l->entry->number }}</a></td>
                            <td class="max-w-sm truncate">{{ $l->entry->memo }}</td>
                            <td>{{ $l->entry->reference ?? '—' }}</td>
                            <td class="num text-emerald-700">{{ (float) $l->debit ? fin_amount($l->debit) : '' }}</td>
                            <td class="num text-red-700">{{ (float) $l->credit ? fin_amount($l->credit) : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-100 px-5 py-3">{{ $lines->links() }}</div>
        @endif
    </x-fin.card>

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="account-edit" title="Edit money account">
            <form method="POST" action="{{ route('fin.money.update', $account) }}" class="space-y-4">
                @csrf @method('PUT')
                <x-fin.field label="Account name" name="name" required :value="$account->name" />
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Number" name="number" :value="$account->number" />
                    <x-fin.field label="Provider" name="provider" :value="$account->provider" />
                </div>
                <x-fin.field label="Branch" name="branch" :value="$account->branch" />
                <x-fin.field label="Notes" name="notes" type="textarea" :value="$account->notes" />
                <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="is_active" value="1" @checked($account->is_active) class="rounded border-gray-300 text-indigo-600"> Active</label>
                <p class="text-xs text-gray-500">Opening balances cannot be edited after posting. Correct them with a journal entry.</p>
                <div class="flex justify-end"><x-fin.btn>Save</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
