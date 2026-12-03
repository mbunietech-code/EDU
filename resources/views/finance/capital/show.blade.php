<x-fin.layout title="Capital transaction" module="capital" :crumbs="[$entry->label => null]">
    <x-fin.page-head :title="$entry->movementLabel()" :subtitle="$entry->label">
        <x-fin.badge :status="$entry->status" :label="$entry->status === 'legacy' ? 'Historic (not in ledger)' : null" />
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card title="Details">
                <dl class="fin-dl">
                    <div><dt>Amount</dt><dd class="text-lg font-semibold">{{ fin_money($entry->amount) }}</dd></div>
                    <div><dt>Date</dt><dd>{{ fin_date($entry->received_at ?? $entry->created_at) }}</dd></div>
                    <div><dt>Money account</dt><dd>{{ $entry->moneyAccount?->name ?? '—' }}</dd></div>
                    <div><dt>Owner / lender</dt><dd>{{ $entry->owner_name ?? $entry->source }}</dd></div>
                    <div><dt>Control number</dt><dd>{{ $entry->control_number ?? '-' }}</dd></div>
                    <div><dt>Reference</dt><dd>{{ $entry->reference ?? '—' }}</dd></div>
                    <div><dt>Recorded by</dt><dd>{{ $entry->creator?->name ?? '—' }} · {{ $entry->created_at?->format('d M Y H:i') }}</dd></div>
                    @if ($entry->approver)<div><dt>Approved by</dt><dd>{{ $entry->approver->name }} · {{ $entry->approved_at?->format('d M Y H:i') }}</dd></div>@endif
                    @if ($entry->notes)<div class="sm:col-span-2"><dt>Notes</dt><dd class="whitespace-pre-line">{{ $entry->notes }}</dd></div>@endif
                </dl>
                @if ($entry->status === 'legacy')
                    <p class="mt-4 rounded-lg bg-gray-100 px-3 py-2 text-xs text-gray-900">Recorded in the main site before the ledger existed. Post it from Audit Trail & Settings → Historic records.</p>
                @endif
            </x-fin.card>

            @if (fin_can('finance.prepare'))
                <x-fin.card title="Owner and control number" subtitle="Used to group this director's credit, repayments and outstanding balance.">
                    <form method="POST" action="{{ route('fin.capital.update', $entry) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @csrf
                        @method('PUT')
                        <x-fin.field label="Description" name="label" :value="$entry->label" required />
                        <x-fin.field label="Owner / lender" name="owner_name" :value="$entry->owner_name ?? $entry->source" />
                        <x-fin.field label="Control number" name="control_number" :value="$entry->control_number"
                            hint="The reference this director uses when depositing, e.g. 5001." />
                        <x-fin.field label="Reference" name="reference" :value="$entry->reference" />
                        <div class="sm:col-span-2">
                            <x-fin.field label="Notes" name="notes" type="textarea" :value="$entry->notes" />
                        </div>
                        <div class="flex justify-end sm:col-span-2">
                            <x-fin.btn variant="secondary" icon="check">Save details</x-fin.btn>
                        </div>
                    </form>
                </x-fin.card>
            @endif

            @if ($entry->journal)
                <x-fin.card title="Ledger posting" :subtitle="$entry->journal->number" flush>
                    <x-slot:actions><a class="fin-link text-xs" href="{{ route('fin.ledger.journals.show', $entry->journal) }}">Open journal</a></x-slot:actions>
                    @include('finance.partials.journal-lines', ['lines' => $entry->journal->lines])
                </x-fin.card>
            @endif

            @if ($outstanding !== null)
                <x-fin.card title="Loan repayments" :subtitle="'Outstanding '.fin_money($outstanding)" flush>
                    @if ($entry->repayments->isEmpty())
                        <x-fin.empty title="No repayments yet" icon="banknotes" />
                    @else
                        <div class="fin-scroll">
                            <table class="fin-table">
                                <thead><tr><th>Date</th><th>From</th><th>Reference</th><th class="num">Amount</th></tr></thead>
                                <tbody>
                                @foreach ($entry->repayments as $r)
                                    <tr><td>{{ fin_date($r->paid_at) }}</td><td>{{ $r->moneyAccount?->name ?? '—' }}</td><td>{{ $r->reference ?? '—' }}</td><td class="num">{{ fin_amount($r->amount) }}</td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @if (fin_can('finance.prepare') && $entry->status === 'posted' && $outstanding > 0)
                        <form method="POST" action="{{ route('fin.capital.repayments.store', $entry) }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">
                            @csrf
                            <x-fin.field label="Amount" name="amount" type="number" required min="1" :value="$outstanding" />
                            <x-fin.field label="Date" name="paid_at" type="date" required :value="today()->toDateString()" />
                            <x-fin.field label="Pay from" name="money_account_id" required :options="$moneyOptions" />
                            <x-fin.field label="Reference" name="reference" />
                            <div class="sm:col-span-4"><x-fin.btn variant="secondary" icon="banknotes">Record repayment (sent for approval)</x-fin.btn></div>
                        </form>
                    @endif
                </x-fin.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$entry" />
            <x-fin.attachments :owner="$entry" title="Evidence" />
        </div>
    </div>
</x-fin.layout>
