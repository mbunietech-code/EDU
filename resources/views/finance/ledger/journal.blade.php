<x-fin.layout :title="$entry->number" module="ledger" :crumbs="['Journals' => route('fin.ledger.index', ['tab' => 'journals']), $entry->number => null]">
    <x-fin.page-head :title="'Journal '.$entry->number" :subtitle="$entry->memo">
        <x-fin.badge :status="$entry->status" />
        @if ($source)<x-fin.btn variant="secondary" icon="link" :href="$source">Source: {{ $entry->sourceLabel() }}</x-fin.btn>@endif
        @if ($entry->isPosted() && fin_can('finance.post') && in_array($entry->source_type, \App\Finance\Models\JournalEntry::REVERSIBLE_SOURCES))
            <x-fin.btn variant="secondary" icon="return" type="button" x-data x-on:click="$dispatch('open-modal', 'reverse')">Reverse</x-fin.btn>
        @endif
    </x-fin.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card>
                <dl class="fin-dl lg:grid-cols-4">
                    <div><dt>Date</dt><dd>{{ fin_date($entry->entry_date) }}</dd></div>
                    <div><dt>Period</dt><dd>{{ $entry->period?->name ?? '—' }}</dd></div>
                    <div><dt>Amount</dt><dd class="font-semibold">{{ fin_money($entry->total) }}</dd></div>
                    <div><dt>Reference</dt><dd>{{ $entry->reference ?? '—' }}</dd></div>
                    <div><dt>Prepared by</dt><dd>{{ $entry->creator?->name ?? 'System' }} · {{ $entry->created_at->format('d M Y H:i') }}</dd></div>
                    <div><dt>Approved by</dt><dd>{{ $entry->approver?->name ?? '—' }}</dd></div>
                    <div><dt>Posted</dt><dd>{{ $entry->posted_at?->format('d M Y H:i') ?? 'Not posted' }}</dd></div>
                    <div><dt>Source</dt><dd>{{ $entry->sourceLabel() }}{{ $entry->source_id ? ' #'.$entry->source_id : '' }}</dd></div>
                </dl>
                @if ($entry->reversedBy)
                    <p class="mt-4 rounded-lg bg-gray-50 px-3 py-2 text-sm">Reversed by <a class="fin-link" href="{{ route('fin.ledger.journals.show', $entry->reversedBy) }}">{{ $entry->reversedBy->number }}</a>: {{ $entry->reversal_reason }}</p>
                @endif
                @if ($entry->reversalOf)
                    <p class="mt-4 rounded-lg bg-gray-50 px-3 py-2 text-sm">Reverses <a class="fin-link" href="{{ route('fin.ledger.journals.show', $entry->reversalOf) }}">{{ $entry->reversalOf->number }}</a></p>
                @endif
            </x-fin.card>
            <x-fin.card title="Lines" flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Account</th><th>Description</th><th>Money account / cost centre</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
                        <tbody>
                        @foreach ($entry->lines as $l)
                            <tr><td><a class="fin-link" href="{{ route('fin.ledger.accounts.show', $l->gl_account_id) }}">{{ $l->account->label() }}</a></td><td class="max-w-xs truncate text-gray-600">{{ $l->description }}</td><td class="text-xs text-gray-500">{{ $l->moneyAccount?->name }} {{ $l->department?->name }}</td><td class="num">{{ (float) $l->debit ? fin_amount($l->debit) : '' }}</td><td class="num">{{ (float) $l->credit ? fin_amount($l->credit) : '' }}</td></tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="3">Totals</td><td class="num">{{ fin_amount($entry->lines->sum('debit')) }}</td><td class="num">{{ fin_amount($entry->lines->sum('credit')) }}</td></tr></tfoot>
                    </table>
                </div>
            </x-fin.card>
        </div>
        <div class="space-y-6">
            @if ($entry->is_manual)<x-fin.approval-panel :doc="$entry" />@endif
            <x-fin.attachments :owner="$entry" />
        </div>
    </div>
    <x-fin.modal name="reverse" title="Reverse {{ $entry->number }}">
        <form method="POST" action="{{ route('fin.ledger.journals.reverse', $entry) }}" class="space-y-4">
            @csrf
            <p class="text-sm text-gray-600">A mirror entry is posted. The original is never edited or deleted.</p>
            <x-fin.field label="Reason" name="reason" type="textarea" required />
            <x-fin.field label="Reversal date" name="date" type="date" :value="today()->toDateString()" hint="Must be in an open period." />
            <div class="flex justify-end"><x-fin.btn variant="danger" data-confirm="Post the reversal?">Reverse entry</x-fin.btn></div>
        </form>
    </x-fin.modal>
</x-fin.layout>
