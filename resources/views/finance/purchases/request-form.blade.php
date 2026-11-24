<x-fin.layout :title="$pr->exists ? 'Edit request' : 'Request purchase'" module="purchases" :crumbs="[($pr->exists ? $pr->number : 'New request') => null]">
    <x-fin.page-head :title="$pr->exists ? 'Edit purchase request '.$pr->number : 'Request a purchase'" subtitle="Describe what is needed and why. The Head of Finance approves before anything is ordered." />
    @php
        $items = collect(old('items', $pr->exists ? $pr->items->toArray() : []))->map(fn ($i) => ['description' => $i['description'] ?? '', 'quantity' => (float) ($i['quantity'] ?? 1), 'unit_cost' => (float) ($i['unit_cost'] ?? 0)])->values()->all() ?: [['description' => '', 'quantity' => 1, 'unit_cost' => 0]];
    @endphp
    <form method="POST" action="{{ $pr->exists ? route('fin.purchases.requests.update', $pr) : route('fin.purchases.requests.store') }}" class="space-y-6">
        @csrf
        @if ($pr->exists) @method('PUT') @endif
        <x-fin.card title="Request">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-fin.field label="What is needed" name="title" required maxlength="200" :value="$pr->title" class="sm:col-span-2" placeholder="e.g. Two laptops for the research team" />
                <x-fin.field label="Cost centre" name="finance_department_id" :options="$departments" blank="None" :value="$pr->finance_department_id" />
                <x-fin.field label="Suggested supplier" name="supplier_id" :options="$supplierOptions" blank="Not decided" :value="$pr->supplier_id" />
                <x-fin.field label="Needed by" name="needed_by" type="date" :value="$pr->needed_by?->toDateString()" />
                <x-fin.field label="Justification" name="justification" type="textarea" :value="$pr->justification" class="sm:col-span-2" />
            </div>
        </x-fin.card>
        <x-fin.card title="Items" x-data="{ items: @js($items), total() { return this.items.reduce((s, i) => s + (Number(i.quantity) || 0) * (Number(i.unit_cost) || 0), 0) } }">
            <div class="space-y-2">
                <template x-for="(item, i) in items" :key="i">
                    <div class="grid grid-cols-12 gap-2">
                        <input class="col-span-12 rounded-lg border-gray-300 text-sm sm:col-span-7" :name="`items[${i}][description]`" x-model="item.description" placeholder="Item or service" maxlength="255" required aria-label="Description">
                        <input class="col-span-4 rounded-lg border-gray-300 text-right text-sm sm:col-span-1" type="number" step="0.01" min="0.01" :name="`items[${i}][quantity]`" x-model.number="item.quantity" aria-label="Quantity">
                        <input class="col-span-6 rounded-lg border-gray-300 text-right text-sm sm:col-span-3" type="number" step="0.01" min="0" :name="`items[${i}][unit_cost]`" x-model.number="item.unit_cost" placeholder="Estimated unit cost" aria-label="Unit cost">
                        <button type="button" class="col-span-2 rounded-lg text-gray-400 hover:bg-red-50 hover:text-red-600 sm:col-span-1" @click="items.length > 1 && items.splice(i, 1)" aria-label="Remove item"><x-fin.icon name="trash" class="mx-auto h-4 w-4" /></button>
                    </div>
                </template>
            </div>
            <div class="mt-4 flex items-center justify-between border-t border-gray-100 pt-4">
                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50" @click="items.push({ description: '', quantity: 1, unit_cost: 0 })"><x-fin.icon name="plus" class="h-4 w-4" /> Add item</button>
                <p class="text-sm">Estimated total <span class="ml-2 text-base font-semibold tabular-nums" x-text="'TZS ' + total().toLocaleString()"></span></p>
            </div>
        </x-fin.card>
        <div class="flex flex-wrap justify-end gap-2">
            <x-fin.btn variant="secondary" :href="route('fin.purchases.index', ['tab' => 'requests'])">Cancel</x-fin.btn>
            <x-fin.btn variant="secondary" name="after" value="draft">Save draft</x-fin.btn>
            <x-fin.btn name="after" value="submit" icon="send">Save and send for approval</x-fin.btn>
        </div>
    </form>
</x-fin.layout>
