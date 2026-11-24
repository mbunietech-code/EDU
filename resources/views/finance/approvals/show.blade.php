<x-fin.layout :title="$approval->title" module="approvals" :crumbs="[$approval->title => null]">
    <x-fin.page-head :title="$approval->title" :subtitle="$approval->typeLabel().' · '.fin_money($approval->amount)">
        <x-fin.badge :status="$approval->status" />
        @if ($url)<x-fin.btn variant="secondary" icon="eye" :href="$url">Open document</x-fin.btn>@endif
    </x-fin.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-fin.card title="Document" class="lg:col-span-2">
            <dl class="fin-dl">
                @foreach (collect($doc->getAttributes())->except(['id', 'bank_account_number', 'created_at', 'updated_at', 'created_by', 'approved_by', 'journal_entry_id'])->filter(fn ($v) => $v !== null && $v !== '' && ! is_array($v)) as $k => $v)
                    <div><dt>{{ str_replace('_', ' ', $k) }}</dt><dd class="break-words">{{ is_numeric($v) && str_contains($k, 'amount') ? fin_money($v) : \Illuminate\Support\Str::limit((string) $v, 200) }}</dd></div>
                @endforeach
                @if ($doc->getAttribute('bank_account_number'))<div><dt>bank account number</dt><dd>••••{{ substr((string) $doc->bank_account_number, -4) }} (approver sees last four digits only)</dd></div>@endif
            </dl>
        </x-fin.card>
        <x-fin.approval-panel :doc="$doc" />
    </div>
</x-fin.layout>
