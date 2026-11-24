<x-fin.layout :title="$quote->exists ? 'Edit quote' : 'New quote'" module="sales" :crumbs="[($quote->exists ? $quote->number : 'New quote') => null]">
    <x-fin.page-head :title="$quote->exists ? 'Edit quote '.$quote->number : 'New quote'" subtitle="Quotes do not post to the ledger. Convert an accepted quote into an invoice." />
    @if (! $customers)
        <x-fin.card><x-fin.empty title="Add a customer first" icon="users"><a class="fin-link" href="{{ route('fin.receivables.index', ['tab' => 'customers']) }}">Go to customers</a></x-fin.empty></x-fin.card>
    @else
        <form method="POST" action="{{ $quote->exists ? route('fin.sales.quotes.update', $quote) : route('fin.sales.quotes.store') }}" class="space-y-6">
            @csrf
            @if ($quote->exists) @method('PUT') @endif
            <x-fin.card title="Quote">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-fin.field label="Customer" name="customer_id" required :options="$customers" blank="Choose customer…" :value="$quote->customer_id" />
                    <x-fin.field label="Quote date" name="quote_date" type="date" required :value="$quote->quote_date?->toDateString()" />
                    <x-fin.field label="Valid until" name="valid_until" type="date" :value="$quote->valid_until?->toDateString()" />
                </div>
            </x-fin.card>
            <x-fin.card title="Lines">
                <x-fin.lines-editor mode="sales" :lines="$lines" :accounts="$accounts" :taxCodes="$taxCodes" :products="$products" />
            </x-fin.card>
            <x-fin.card>
                <x-fin.field label="Notes" name="notes" type="textarea" :value="$quote->notes" />
                <div class="mt-4 flex justify-end gap-2">
                    <x-fin.btn variant="secondary" :href="route('fin.sales.index', ['tab' => 'quotes'])">Cancel</x-fin.btn>
                    <x-fin.btn>Save quote</x-fin.btn>
                </div>
            </x-fin.card>
        </form>
    @endif
</x-fin.layout>
