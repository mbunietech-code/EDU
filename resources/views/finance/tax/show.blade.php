<x-fin.layout :title="$o->approvalTitle()" module="tax" :crumbs="[$o->approvalTitle() => null]">
    <x-fin.page-head :title="$o->approvalTitle()" :subtitle="$o->authority.' · due '.fin_date($o->due_date)">
        <x-fin.badge :status="$o->isOverdue() ? 'overdue' : $o->status" />
    </x-fin.page-head>
    <div class="mb-6 overflow-x-auto">
        <ol class="flex min-w-max items-center gap-2 text-xs">
            @foreach (['draft' => 'Draft', 'prepared' => 'Prepared', 'verified' => 'Verified', 'approved' => 'Approved', 'filed' => 'Filed', 'paid' => 'Paid'] as $k => $label)
                @php $idx = array_search($k, \App\Finance\Models\TaxObligation::FLOW); $cur = array_search($o->status === 'pending_approval' ? 'verified' : $o->status, \App\Finance\Models\TaxObligation::FLOW); @endphp
                <li class="flex items-center gap-2"><span class="rounded-full px-3 py-1 font-medium {{ $cur !== false && $idx <= $cur ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-500' }}">{{ $label }}</span>@if (! $loop->last)<x-fin.icon name="chevron-right" class="h-3 w-3 text-gray-300" />@endif</li>
            @endforeach
        </ol>
    </div>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card>
                <dl class="fin-dl lg:grid-cols-3">
                    <div><dt>Amount</dt><dd class="text-lg font-semibold">{{ fin_money($o->amount) }}</dd></div>
                    <div><dt>Suggested from ledger</dt><dd>{{ fin_money($suggested) }}</dd></div>
                    <div><dt>Period</dt><dd>{{ fin_date($o->period_start) }} – {{ fin_date($o->period_end) }}</dd></div>
                    <div><dt>Prepared by</dt><dd>{{ $o->preparer?->name ?? '—' }}</dd></div>
                    <div><dt>Verified by</dt><dd>{{ $o->verifier?->name ?? '—' }}</dd></div>
                    <div><dt>Filing reference</dt><dd>{{ $o->filing_reference ?? '—' }}</dd></div>
                    <div><dt>Liability account</dt><dd>{{ $o->liabilityAccount?->label() ?? '—' }}</dd></div>
                    @if ($o->notes)<div class="sm:col-span-2"><dt>Notes</dt><dd class="whitespace-pre-line">{{ $o->notes }}</dd></div>@endif
                </dl>
            </x-fin.card>
            @if (fin_can('finance.tax.manage'))
                @if (in_array($o->status, ['draft', 'prepared', 'returned']))
                    <x-fin.card title="1. Prepare the schedule">
                        <form method="POST" action="{{ route('fin.tax.prepare', $o) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:items-end">
                            @csrf
                            <x-fin.field label="Amount" name="amount" type="number" min="0" required :value="(float) $o->amount ?: $suggested" />
                            <x-fin.field label="Workings / notes" name="notes" :value="$o->notes" />
                            <x-fin.btn variant="secondary">{{ $o->status === 'prepared' ? 'Update' : 'Mark prepared' }}</x-fin.btn>
                        </form>
                    </x-fin.card>
                @endif
                @if ($o->status === 'prepared')
                    <x-fin.card title="2. Verify (a different person)">
                        <form method="POST" action="{{ route('fin.tax.verify', $o) }}">@csrf<x-fin.btn icon="tick">Verify and send for approval</x-fin.btn></form>
                    </x-fin.card>
                @endif
                @if ($o->status === 'approved')
                    <x-fin.card title="4. Record the filing" subtitle="File on the authority's portal, then record the reference and attach the acknowledgement.">
                        <form method="POST" action="{{ route('fin.tax.file', $o) }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:items-end">
                            @csrf
                            <x-fin.field label="Filing / acknowledgement no." name="filing_reference" required />
                            <x-fin.field label="Evidence" name="evidence" type="file" />
                            <x-fin.btn>Record filing</x-fin.btn>
                        </form>
                    </x-fin.card>
                @endif
                @if (in_array($o->status, ['approved', 'filed']) && (float) $o->amount > 0)
                    <x-fin.card title="5. Pay">
                        <form method="POST" action="{{ route('fin.tax.pay', $o) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 sm:items-end">
                            @csrf
                            <x-fin.field label="Pay from" name="money_account_id" required :options="$moneyOptions" blank="Choose…" />
                            <x-fin.field label="Paid on" name="paid_on" type="date" required :value="today()->toDateString()" />
                            <x-fin.field label="Control no. / reference" name="reference" />
                            <x-fin.btn variant="success" icon="banknotes">Record payment</x-fin.btn>
                        </form>
                    </x-fin.card>
                @endif
            @endif
            @if ($o->journal)
                <x-fin.card title="Payment posting" :subtitle="$o->journal->number" flush>@include('finance.partials.journal-lines', ['lines' => $o->journal->lines])</x-fin.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$o" />
            <x-fin.attachments :owner="$o" title="Compliance evidence" />
        </div>
    </div>
</x-fin.layout>
