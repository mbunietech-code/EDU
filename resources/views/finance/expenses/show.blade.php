<x-fin.layout :title="$expense->label" module="expenses" :crumbs="[($expense->number ?? 'Expense #'.$expense->id) => null]">
    <x-fin.page-head :title="$expense->label" :subtitle="($expense->number ?? '#'.$expense->id).' · '.($expense->payment_mode === 'claim' ? 'Staff claim by '.($expense->claimant?->name ?? '—') : 'Company paid')">
        <x-fin.badge :status="$expense->status" :label="$expense->status === 'legacy' ? 'Historic' : ($expense->status === 'approved' && $expense->payment_mode === 'claim' ? 'Approved, to reimburse' : null)" />
        @if (fin_can('finance.prepare'))
            @if (in_array($expense->status, ['draft', 'returned']))
                <x-fin.btn variant="secondary" icon="pencil" :href="route('fin.expenses.edit', $expense)">Edit</x-fin.btn>
                <form method="POST" action="{{ route('fin.expenses.submit', $expense) }}">@csrf<x-fin.btn icon="send">Send for approval</x-fin.btn></form>
            @endif
            @if ($expense->hasReceipt() && ! $expense->receipt_verified_at && ! in_array($expense->status, ['legacy', 'rejected']))
                <form method="POST" action="{{ route('fin.expenses.verify', $expense) }}">@csrf<x-fin.btn variant="secondary" icon="tick">Verify receipt</x-fin.btn></form>
            @endif
        @endif
    </x-fin.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card>
                <dl class="fin-dl lg:grid-cols-3">
                    <div><dt>Amount</dt><dd class="text-lg font-semibold">{{ fin_money((float) $expense->amount + (float) $expense->tax_amount) }}</dd></div>
                    <div><dt>Before VAT / VAT</dt><dd>{{ fin_amount($expense->amount) }} / {{ fin_amount($expense->tax_amount) }}</dd></div>
                    <div><dt>Date</dt><dd>{{ fin_date($expense->spent_at) }}</dd></div>
                    <div><dt>Category</dt><dd>{{ $expense->expenseCategory?->name ?? $expense->category ?? '—' }}</dd></div>
                    <div><dt>Cost centre</dt><dd>{{ $expense->department?->name ?? '—' }}</dd></div>
                    <div><dt>{{ $expense->payment_mode === 'claim' ? 'Reimbursed from' : 'Paid from' }}</dt><dd>{{ $expense->moneyAccount?->name ?? '—' }}</dd></div>
                    <div><dt>Reference</dt><dd>{{ $expense->reference ?? '—' }}</dd></div>
                    <div><dt>Receipt</dt><dd>{{ $expense->receipt_verified_at ? 'Verified by '.$expense->verifier?->name.' on '.$expense->receipt_verified_at->format('d M Y') : ($expense->hasReceipt() ? 'Attached, not yet verified' : 'None') }}</dd></div>
                    <div><dt>Recorded by</dt><dd>{{ $expense->creator?->name ?? '—' }}</dd></div>
                    @if ($expense->description)<div class="sm:col-span-2 lg:col-span-3"><dt>Notes</dt><dd class="whitespace-pre-line">{{ $expense->description }}</dd></div>@endif
                </dl>
                @if ($expense->status === 'legacy')
                    <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Recorded in the main site before the ledger existed. Post it from Audit Trail & Settings → Historic records.</p>
                @endif
            </x-fin.card>

            @if ($expense->payment_mode === 'claim' && $expense->status === 'approved' && fin_can('finance.post'))
                <x-fin.card title="Reimburse the claimant" subtitle="Records the payment back to {{ $expense->claimant?->name }} and posts it.">
                    <form method="POST" action="{{ route('fin.expenses.reimburse', $expense) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 sm:items-end">
                        @csrf
                        <x-fin.field label="Pay from" name="money_account_id" required :options="$moneyOptions" blank="Choose…" />
                        <x-fin.field label="Date" name="paid_on" type="date" required :value="today()->toDateString()" />
                        <x-fin.field label="Reference" name="reference" />
                        <x-fin.btn variant="success" icon="banknotes">Reimburse</x-fin.btn>
                    </form>
                </x-fin.card>
            @endif

            @if ($expense->journal)
                <x-fin.card title="Ledger posting" :subtitle="$expense->journal->number" flush>
                    @include('finance.partials.journal-lines', ['lines' => $expense->journal->lines])
                </x-fin.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$expense" />
            <x-fin.attachments :owner="$expense" title="Receipts" />
            @if ($expense->receipt_path)
                <x-fin.card title="Receipt from the main site"><p class="text-xs text-gray-500">Stored by the prod Finance screens at <code>{{ $expense->receipt_path }}</code>. It moves with the integration.</p></x-fin.card>
            @endif
        </div>
    </div>
</x-fin.layout>
