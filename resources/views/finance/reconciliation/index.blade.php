<x-fin.layout title="Bank reconciliation" module="reconciliation">
    <x-fin.page-head no="13" title="Bank reconciliation" subtitle="Import a statement, match it to the ledger, investigate exceptions and close the period.">
        <x-fin.btn variant="secondary" icon="download" :href="route('fin.reconciliation.template')">CSV template</x-fin.btn>
        <x-fin.btn icon="upload" type="button" x-data x-on:click="$dispatch('open-modal', 'import')">Import statement</x-fin.btn>
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Open reconciliations" :value="$open" hint="Statements still being matched" :tone="$open ? 'warn' : 'default'" />
        <x-fin.kpi label="Unmatched lines" :value="$unmatched" hint="Unmatched or under investigation" :tone="$unmatched ? 'warn' : 'default'" />
        <x-fin.kpi label="Last closed" :value="$lastClosed ? fin_date($lastClosed->period_end) : '—'" :hint="$lastClosed ? $lastClosed->moneyAccount?->name : 'Nothing reconciled yet'" />
    </div>

    <p class="mt-4 rounded-lg border border-gray-200 bg-white px-4 py-3 text-xs text-gray-600">
        Bank feeds: automatic feeds need an agreement and API access from each bank or mobile money provider (blueprint p.23 rule 07). Until then, download the statement as CSV from online banking and import it here.
    </p>

    <x-fin.card class="mt-6" flush>
        <form method="GET" class="fin-filter border-b border-gray-100 p-4">
            <select name="account" class="rounded-lg border-gray-300 text-sm" aria-label="Account"><option value="">All accounts</option>@foreach ($accounts as $id => $n)<option value="{{ $id }}" @selected((string) request('account') === (string) $id)>{{ $n }}</option>@endforeach</select>
            <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="">All</option><option value="open" @selected(request('status') === 'open')>Open</option><option value="closed" @selected(request('status') === 'closed')>Closed</option></select>
            <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
        </form>
        @if ($statements->isEmpty())
            <x-fin.empty title="No statements imported" icon="scale">Import a CSV statement for a bank or mobile money account to start reconciling.</x-fin.empty>
        @else
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Account</th><th>Period</th><th>File</th><th class="num">Lines</th><th class="num">Open</th><th>Status</th><th class="num">Closing balance</th></tr></thead>
                    <tbody>
                    @foreach ($statements as $s)
                        <tr>
                            <td><a class="fin-link" href="{{ route('fin.reconciliation.show', $s) }}">{{ $s->moneyAccount?->name }}</a></td>
                            <td>{{ fin_date($s->period_start) }} – {{ fin_date($s->period_end) }}</td>
                            <td class="max-w-[12rem] truncate text-xs text-gray-500">{{ $s->source_file }}</td>
                            <td class="num">{{ $s->lines_count }}</td>
                            <td class="num {{ $s->open_count ? 'text-amber-700' : '' }}">{{ $s->open_count }}</td>
                            <td><x-fin.badge :status="$s->status" /></td>
                            <td class="num">{{ fin_amount($s->closing_balance) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-100 px-5 py-3">{{ $statements->links() }}</div>
        @endif
    </x-fin.card>

    <x-fin.modal name="import" title="Import bank / mobile money statement" width="max-w-xl" :show="request()->boolean('new') || $errors->has('file')">
        @if (! $moneyOptions)
            <p class="text-sm text-gray-600">Create a money account linked to the ledger first.</p>
        @else
            <form method="POST" action="{{ route('fin.reconciliation.import') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <x-fin.field label="Account" name="money_account_id" required :options="$moneyOptions" blank="Choose…" :value="request('account')" />
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Statement from" name="period_start" type="date" required :value="today()->startOfMonth()->toDateString()" />
                    <x-fin.field label="Statement to" name="period_end" type="date" required :value="today()->toDateString()" />
                    <x-fin.field label="Opening balance (statement)" name="opening_balance" type="number" required value="0" />
                    <x-fin.field label="Closing balance (statement)" name="closing_balance" type="number" required />
                </div>
                <x-fin.field label="CSV file" name="file" type="file" required accept=".csv,.txt" hint="Columns: date, description, reference, amount (+ in / - out). Or debit and credit columns." />
                <div class="flex justify-end"><x-fin.btn icon="upload">Import and auto-match</x-fin.btn></div>
            </form>
        @endif
    </x-fin.modal>
</x-fin.layout>
