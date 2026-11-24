<x-fin.layout :title="$invoice->exists ? 'Edit invoice' : 'Create invoice'" module="sales" :crumbs="[($invoice->exists ? $invoice->number : 'New invoice') => null]">
    <x-fin.page-head :title="$invoice->exists ? 'Edit invoice '.$invoice->number : 'Create invoice'" subtitle="Draft invoices can be edited. Issuing posts the sale to the ledger (Dr receivables, Cr revenue and VAT)." />
    @if (! $customers)
        <x-fin.card><x-fin.empty title="Add a customer first" icon="users"><a class="fin-link" href="{{ route('fin.receivables.index', ['tab' => 'customers']) }}">Go to customers</a></x-fin.empty></x-fin.card>
    @else
        <form method="POST" action="{{ $invoice->exists ? route('fin.sales.invoices.update', $invoice) : route('fin.sales.invoices.store') }}" class="space-y-6">
            @csrf
            @if ($invoice->exists) @method('PUT') @endif
            <x-fin.card title="Invoice">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-fin.field label="Customer" name="customer_id" required :options="$customers" blank="Choose customer…" :value="$invoice->customer_id" />
                    <x-fin.field label="Issue date" name="issue_date" type="date" required :value="$invoice->issue_date?->toDateString()" />
                    <x-fin.field label="Due date" name="due_date" type="date" required :value="$invoice->due_date?->toDateString()" />
                </div>
            </x-fin.card>
            <x-fin.card title="Lines">
                <x-fin.lines-editor mode="sales" :lines="$lines" :accounts="$accounts" :taxCodes="$taxCodes" :products="$products" />
            </x-fin.card>
            <x-fin.card>
                <x-fin.field label="Notes shown on the invoice" name="notes" type="textarea" :value="$invoice->notes" />
                <div class="mt-4 flex flex-wrap justify-end gap-2">
                    <x-fin.btn variant="secondary" :href="$invoice->exists ? route('fin.sales.invoices.show', $invoice) : route('fin.sales.index')">Cancel</x-fin.btn>
                    <x-fin.btn variant="secondary" name="after" value="draft">Save draft</x-fin.btn>
                    <x-fin.btn name="after" value="issue" icon="send" data-confirm="Issue this invoice and post it to the ledger? It cannot be edited afterwards.">Save and issue</x-fin.btn>
                </div>
            </x-fin.card>
        </form>
    @endif
</x-fin.layout>
