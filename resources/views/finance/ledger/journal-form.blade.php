<x-fin.layout title="Create journal" module="ledger" :crumbs="['New journal' => null]">
    <x-fin.page-head title="Create journal entry" subtitle="For adjustments, accruals, opening balances and corrections. Debits must equal credits. A second person approves before it posts." />
    @php
        $rows = collect(old('lines', []))->map(fn ($l) => ['account' => (string) ($l['account'] ?? ''), 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0), 'description' => $l['description'] ?? '', 'department_id' => (string) ($l['department_id'] ?? '')])->values()->all()
            ?: [['account' => '', 'debit' => 0, 'credit' => 0, 'description' => '', 'department_id' => ''], ['account' => '', 'debit' => 0, 'credit' => 0, 'description' => '', 'department_id' => '']];
    @endphp
    <form method="POST" action="{{ route('fin.ledger.journals.store') }}" enctype="multipart/form-data" class="space-y-6" x-data="finJournal(@js($rows))">
        @csrf
        <x-fin.card title="Entry">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-fin.field label="Date" name="entry_date" type="date" required :value="today()->toDateString()" />
                <x-fin.field label="Memo" name="memo" required maxlength="255" class="sm:col-span-2" placeholder="e.g. Accrue November internet bill" />
                <x-fin.field label="Reference" name="reference" />
                <x-fin.field label="Supporting document" name="support" type="file" class="sm:col-span-2" />
            </div>
        </x-fin.card>
        <x-fin.card title="Lines">
            <div class="space-y-2">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="grid grid-cols-2 gap-2 rounded-lg border border-gray-200 p-2 lg:grid-cols-12 lg:border-0 lg:p-0">
                        <select :name="`lines[${i}][account]`" x-model="row.account" class="col-span-2 rounded-lg border-gray-300 text-sm lg:col-span-4" aria-label="Account">
                            <option value="">Choose account…</option>
                            @foreach ($accounts as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
                        </select>
                        <input :name="`lines[${i}][description]`" x-model="row.description" placeholder="Line description" class="col-span-2 rounded-lg border-gray-300 text-sm lg:col-span-3" aria-label="Description">
                        <select :name="`lines[${i}][department_id]`" x-model="row.department_id" class="col-span-2 rounded-lg border-gray-300 text-sm lg:col-span-2" aria-label="Cost centre">
                            <option value="">No cost centre</option>
                            @foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach
                        </select>
                        <input type="number" step="0.01" min="0" :name="`lines[${i}][debit]`" x-model.number="row.debit" @input="if (row.debit > 0) row.credit = 0" placeholder="Debit" class="rounded-lg border-gray-300 text-right text-sm lg:col-span-1" aria-label="Debit">
                        <input type="number" step="0.01" min="0" :name="`lines[${i}][credit]`" x-model.number="row.credit" @input="if (row.credit > 0) row.debit = 0" placeholder="Credit" class="rounded-lg border-gray-300 text-right text-sm lg:col-span-1" aria-label="Credit">
                        <button type="button" @click="remove(i)" class="rounded-md text-gray-400 hover:bg-red-50 hover:text-red-600 lg:col-span-1" aria-label="Remove line"><x-fin.icon name="trash" class="mx-auto h-4 w-4" /></button>
                    </div>
                </template>
            </div>
            <div class="mt-4 flex flex-col gap-3 border-t border-gray-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                <button type="button" @click="add()" class="inline-flex items-center gap-1.5 self-start rounded-lg px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50"><x-fin.icon name="plus" class="h-4 w-4" /> Add line</button>
                <div class="flex items-center gap-4 text-sm">
                    <span>Debit <strong class="tabular-nums" x-text="fmt(debit())"></strong></span>
                    <span>Credit <strong class="tabular-nums" x-text="fmt(credit())"></strong></span>
                    <span :class="balanced() ? 'text-emerald-700' : 'text-red-700'" class="font-semibold" x-text="balanced() ? 'Balanced' : 'Difference ' + fmt(Math.abs(debit() - credit()))"></span>
                </div>
            </div>
        </x-fin.card>
        <div class="flex justify-end gap-2">
            <x-fin.btn variant="secondary" :href="route('fin.ledger.index', ['tab' => 'journals'])">Cancel</x-fin.btn>
            <x-fin.btn icon="send" ::disabled="! balanced()">Send for approval</x-fin.btn>
        </div>
    </form>
</x-fin.layout>
