<x-fin.layout :title="$bill->exists ? 'Edit bill' : 'Record bill'" module="payables" :crumbs="[($bill->exists ? $bill->number : 'New bill') => null]">
    <x-fin.page-head :title="$bill->exists ? 'Edit bill '.$bill->number : 'Record supplier bill'" subtitle="Each line posts to its expense account once approved. VAT goes to VAT input; withholding is held back for TRA." />

    @if (! $supplierOptions)
        <x-fin.card><x-fin.empty title="Add a supplier first" icon="users"><a class="fin-link" href="{{ route('fin.payables.index', ['tab' => 'suppliers']) }}">Go to supplier profiles</a></x-fin.empty></x-fin.card>
    @else
        <form method="POST" action="{{ $bill->exists ? route('fin.payables.bills.update', $bill) : route('fin.payables.bills.store') }}" class="space-y-6">
            @csrf
            @if ($bill->exists) @method('PUT') @endif
            <x-fin.card title="Bill details">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-fin.field label="Supplier" name="supplier_id" required :options="$supplierOptions" blank="Choose supplier…" :value="$bill->supplier_id" />
                    <x-fin.field label="Supplier invoice number" name="supplier_invoice_number" maxlength="80" :value="$bill->supplier_invoice_number" />
                    <x-fin.field label="Cost centre" name="finance_department_id" :options="$departments" blank="None" :value="$bill->finance_department_id" />
                    <x-fin.field label="Bill date" name="bill_date" type="date" required :value="$bill->bill_date?->toDateString()" />
                    <x-fin.field label="Due date" name="due_date" type="date" required :value="$bill->due_date?->toDateString()" />
                </div>
            </x-fin.card>
            <x-fin.card title="Lines">
                <x-fin.lines-editor mode="bill" :lines="$bill->exists ? $bill->lines->toArray() : []" :accounts="$accounts" :taxCodes="$taxCodes" />
            </x-fin.card>
            <x-fin.card>
                <x-fin.field label="Notes" name="notes" type="textarea" :value="$bill->notes" />
                <div class="mt-4 flex flex-wrap justify-end gap-2">
                    <x-fin.btn variant="secondary" :href="$bill->exists ? route('fin.payables.bills.show', $bill) : route('fin.payables.index')">Cancel</x-fin.btn>
                    <x-fin.btn variant="secondary" name="after" value="draft">Save draft</x-fin.btn>
                    <x-fin.btn name="after" value="submit" icon="send">Save and send for approval</x-fin.btn>
                </div>
            </x-fin.card>
        </form>
    @endif
</x-fin.layout>
