<x-fin.layout :title="$budget->exists ? 'Edit budget' : 'Create budget'" module="budgets" :crumbs="[($budget->exists ? $budget->name : 'New budget') => null]">
    <x-fin.page-head :title="$budget->exists ? 'Edit '.$budget->name : 'Create budget'" subtitle="Enter an annual amount (spread evenly) or switch a line to monthly amounts." />
    @php
        $rows = collect(old('lines', $lines))->map(fn ($l) => [
            'gl_account_id' => (string) ($l['gl_account_id'] ?? ''),
            'mode' => ! empty($l['months']) && array_sum(array_map('floatval', (array) $l['months'])) > 0 ? 'monthly' : 'annual',
            'annual' => (float) ($l['annual'] ?? (isset($l['months']) ? array_sum(array_map('floatval', (array) $l['months'])) : 0)),
            'months' => array_map('floatval', array_pad((array) ($l['months'] ?? []), 12, 0)),
        ])->values()->all() ?: [['gl_account_id' => '', 'mode' => 'annual', 'annual' => 0, 'months' => array_fill(0, 12, 0)]];
    @endphp
    <form method="POST" action="{{ $budget->exists ? route('fin.budgets.update', $budget) : route('fin.budgets.store') }}" class="space-y-6"
          x-data="{ rows: @js($rows), total() { return this.rows.reduce((s, r) => s + (r.mode === 'annual' ? Number(r.annual) || 0 : r.months.reduce((a, b) => a + (Number(b) || 0), 0)), 0) } }">
        @csrf
        @if ($budget->exists) @method('PUT') @endif
        <x-fin.card title="Budget">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-fin.field label="Name" name="name" required :value="$budget->name" />
                <x-fin.field label="Fiscal year" name="fiscal_year" type="number" step="1" required :value="$budget->fiscal_year" />
                <x-fin.field label="Department" name="finance_department_id" :options="$departments" blank="Company-wide" :value="$budget->finance_department_id" />
            </div>
        </x-fin.card>
        <x-fin.card title="Lines">
            <div class="space-y-4">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="rounded-lg border border-gray-200 p-3">
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-12 sm:items-center">
                            <select :name="`lines[${i}][gl_account_id]`" x-model="row.gl_account_id" class="rounded-lg border-gray-300 text-sm sm:col-span-6" aria-label="Account">
                                <option value="">Choose account…</option>
                                @foreach ($accounts as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
                            </select>
                            <div class="flex gap-1 sm:col-span-3">
                                <button type="button" @click="row.mode = 'annual'" :class="row.mode === 'annual' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700'" class="flex-1 rounded-lg px-2 py-2 text-xs font-medium">Annual</button>
                                <button type="button" @click="row.mode = 'monthly'" :class="row.mode === 'monthly' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700'" class="flex-1 rounded-lg px-2 py-2 text-xs font-medium">Monthly</button>
                            </div>
                            <input x-show="row.mode === 'annual'" type="number" step="0.01" min="0" :name="row.mode === 'annual' ? `lines[${i}][annual]` : ''" x-model.number="row.annual" placeholder="Annual amount" class="rounded-lg border-gray-300 text-right text-sm sm:col-span-2" aria-label="Annual amount">
                            <span x-show="row.mode === 'monthly'" class="text-right text-sm font-medium tabular-nums sm:col-span-2" x-text="row.months.reduce((a, b) => a + (Number(b) || 0), 0).toLocaleString()"></span>
                            <button type="button" @click="rows.length > 1 && rows.splice(i, 1)" class="justify-self-end rounded-md p-1 text-gray-400 hover:bg-red-50 hover:text-red-600 sm:col-span-1" aria-label="Remove line"><x-fin.icon name="trash" class="h-4 w-4" /></button>
                        </div>
                        <div x-show="row.mode === 'monthly'" x-cloak class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-6 lg:grid-cols-12">
                            @foreach ($months as $m => $label)
                                <label class="text-[11px] text-gray-500">{{ $label }}<input type="number" step="0.01" min="0" :name="row.mode === 'monthly' ? `lines[${i}][months][{{ $m }}]` : ''" x-model.number="row.months[{{ $m }}]" class="mt-0.5 w-full rounded-md border-gray-300 px-1.5 py-1 text-right text-xs"></label>
                            @endforeach
                        </div>
                    </div>
                </template>
            </div>
            <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-4">
                <button type="button" @click="rows.push({ gl_account_id: '', mode: 'annual', annual: 0, months: Array(12).fill(0) })" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50"><x-fin.icon name="plus" class="h-4 w-4" /> Add line</button>
                <p class="text-sm">Total <span class="ml-2 text-base font-semibold tabular-nums" x-text="'TZS ' + total().toLocaleString()"></span></p>
            </div>
        </x-fin.card>
        <x-fin.card>
            <x-fin.field label="Notes / assumptions" name="notes" type="textarea" :value="$budget->notes" />
            <div class="mt-4 flex flex-wrap justify-end gap-2">
                <x-fin.btn variant="secondary" :href="route('fin.budgets.index', ['tab' => 'budgets'])">Cancel</x-fin.btn>
                <x-fin.btn variant="secondary" name="after" value="draft">Save draft</x-fin.btn>
                <x-fin.btn name="after" value="submit" icon="send">Save and send for approval</x-fin.btn>
            </div>
        </x-fin.card>
    </form>
</x-fin.layout>
