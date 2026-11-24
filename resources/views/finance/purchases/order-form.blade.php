<x-fin.layout :title="$po->exists ? 'Edit order' : 'Purchase order'" module="purchases" :crumbs="[($po->exists ? $po->number : 'New order') => null]">
    <x-fin.page-head :title="$po->exists ? 'Edit purchase order '.$po->number : 'New purchase order'" subtitle="Orders are approved before goods or services are received." />
    @if (! $supplierOptions)
        <x-fin.card><x-fin.empty title="Add a supplier first" icon="users"><a class="fin-link" href="{{ route('fin.payables.index', ['tab' => 'suppliers']) }}">Go to supplier profiles</a></x-fin.empty></x-fin.card>
    @else
        <form method="POST" action="{{ $po->exists ? route('fin.purchases.orders.update', $po) : route('fin.purchases.orders.store') }}" class="space-y-6">
            @csrf
            @if ($po->exists) @method('PUT') @endif
            <x-fin.card title="Order">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <x-fin.field label="Supplier" name="supplier_id" required :options="$supplierOptions" blank="Choose…" :value="$po->supplier_id" />
                    <x-fin.field label="From purchase request" name="purchase_request_id" :options="$requests + ($po->purchase_request_id && ! isset($requests[$po->purchase_request_id]) ? [$po->purchase_request_id => 'Request #'.$po->purchase_request_id] : [])" blank="None" :value="$po->purchase_request_id" />
                    <x-fin.field label="Order date" name="order_date" type="date" required :value="$po->order_date?->toDateString()" />
                    <x-fin.field label="Expected delivery" name="expected_date" type="date" :value="$po->expected_date?->toDateString()" />
                </div>
            </x-fin.card>
            <x-fin.card title="Lines">
                <x-fin.lines-editor mode="purchase" :lines="$lines" :accounts="$accounts" :taxCodes="$taxCodes" />
            </x-fin.card>
            <x-fin.card>
                <x-fin.field label="Notes for the supplier" name="notes" type="textarea" :value="$po->notes" />
                <div class="mt-4 flex flex-wrap justify-end gap-2">
                    <x-fin.btn variant="secondary" :href="route('fin.purchases.index', ['tab' => 'orders'])">Cancel</x-fin.btn>
                    <x-fin.btn variant="secondary" name="after" value="draft">Save draft</x-fin.btn>
                    <x-fin.btn name="after" value="submit" icon="send">Save and send for approval</x-fin.btn>
                </div>
            </x-fin.card>
        </form>
    @endif
</x-fin.layout>
