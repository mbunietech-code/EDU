@props([
    'lines' => [],            // existing lines
    'mode' => 'sales',        // sales | purchase | bill
    'accounts' => [],         // id => label
    'taxCodes' => [],         // collection of TaxCode
    'products' => [],         // id => [name, price] (sales only)
])
@php
    $priceKey = $mode === 'sales' ? 'unit_price' : 'unit_cost';
    $rows = collect(old('lines', $lines))->map(fn ($l) => [
        'description' => $l['description'] ?? '',
        'product_id' => $l['product_id'] ?? '',
        'gl_account_id' => (string) ($l['gl_account_id'] ?? ''),
        'quantity' => (float) ($l['quantity'] ?? 1),
        'price' => (float) ($l[$priceKey] ?? 0),
        'tax_code_id' => (string) ($l['tax_code_id'] ?? ''),
        'withholding_code_id' => (string) ($l['withholding_code_id'] ?? ''),
    ])->values()->all();
    if (! $rows) {
        $rows = [['description' => '', 'product_id' => '', 'gl_account_id' => '', 'quantity' => 1, 'price' => 0, 'tax_code_id' => '', 'withholding_code_id' => '']];
    }
    $vat = collect($taxCodes)->where('kind', 'vat')->mapWithKeys(fn ($t) => [(string) $t->id => ['label' => $t->label(), 'rate' => (float) $t->rate]])->all();
    $wht = collect($taxCodes)->where('kind', 'withholding')->mapWithKeys(fn ($t) => [(string) $t->id => ['label' => $t->label(), 'rate' => (float) $t->rate]])->all();
@endphp
<div x-data="finLines(@js($rows), @js($vat), @js($wht), @js($products))" class="space-y-3">
    <div class="hidden grid-cols-12 gap-2 px-1 text-xs font-semibold uppercase tracking-wider text-gray-500 lg:grid">
        <div class="{{ $mode === 'sales' ? 'col-span-4' : 'col-span-3' }}">Description</div>
        <div class="col-span-2">{{ $mode === 'sales' ? 'Product / revenue' : 'Expense account' }}</div>
        <div class="col-span-1 text-right">Qty</div>
        <div class="col-span-2 text-right">{{ $mode === 'sales' ? 'Unit price' : 'Unit cost' }}</div>
        <div class="col-span-1">VAT</div>
        @if ($mode === 'bill')<div class="col-span-1">WHT</div>@endif
        <div class="col-span-1 text-right">Net</div>
    </div>
    <template x-for="(row, i) in rows" :key="i">
        <div class="grid grid-cols-2 gap-2 rounded-lg border border-gray-200 p-3 lg:grid-cols-12 lg:items-start lg:border-0 lg:p-1">
            <div class="col-span-2 {{ $mode === 'sales' ? 'lg:col-span-4' : 'lg:col-span-3' }}">
                <label class="text-xs text-gray-500 lg:sr-only">Description</label>
                <input type="text" :name="`lines[${i}][description]`" x-model="row.description" required maxlength="255" placeholder="What is it for?"
                       class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div class="col-span-2 lg:col-span-2">
                <label class="text-xs text-gray-500 lg:sr-only">{{ $mode === 'sales' ? 'Product' : 'Account' }}</label>
                @if ($mode === 'sales')
                    <select :name="`lines[${i}][product_id]`" x-model="row.product_id" @change="pickProduct(row)" class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Service / other</option>
                        @foreach ($products as $pid => $p)
                            <option value="{{ $pid }}">{{ $p['name'] }}</option>
                        @endforeach
                    </select>
                    <select :name="`lines[${i}][gl_account_id]`" x-model="row.gl_account_id" class="mt-1 block w-full rounded-lg border-gray-300 text-xs text-gray-600 focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Default sales account</option>
                        @foreach ($accounts as $aid => $label)
                            <option value="{{ $aid }}">{{ $label }}</option>
                        @endforeach
                    </select>
                @else
                    <select :name="`lines[${i}][gl_account_id]`" x-model="row.gl_account_id" {{ $mode === 'bill' ? 'required' : '' }} class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Choose account…</option>
                        @foreach ($accounts as $aid => $label)
                            <option value="{{ $aid }}">{{ $label }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div class="lg:col-span-1">
                <label class="text-xs text-gray-500 lg:sr-only">Qty</label>
                <input type="number" step="0.01" min="0.01" :name="`lines[${i}][quantity]`" x-model.number="row.quantity" required
                       class="block w-full rounded-lg border-gray-300 text-right text-sm tabular-nums focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div class="lg:col-span-2">
                <label class="text-xs text-gray-500 lg:sr-only">Price</label>
                <input type="number" step="0.01" min="0" :name="`lines[${i}][{{ $priceKey }}]`" x-model.number="row.price" required
                       class="block w-full rounded-lg border-gray-300 text-right text-sm tabular-nums focus:border-indigo-500 focus:ring-indigo-500">
            </div>
            <div class="lg:col-span-1">
                <label class="text-xs text-gray-500 lg:sr-only">VAT</label>
                <select :name="`lines[${i}][tax_code_id]`" x-model="row.tax_code_id" class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">None</option>
                    <template x-for="(t, id) in vat" :key="id"><option :value="id" x-text="t.label" :selected="row.tax_code_id == id"></option></template>
                </select>
            </div>
            @if ($mode === 'bill')
                <div class="lg:col-span-1">
                    <label class="text-xs text-gray-500 lg:sr-only">WHT</label>
                    <select :name="`lines[${i}][withholding_code_id]`" x-model="row.withholding_code_id" class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">None</option>
                        <template x-for="(t, id) in wht" :key="id"><option :value="id" x-text="t.label" :selected="row.withholding_code_id == id"></option></template>
                    </select>
                </div>
            @endif
            <div class="flex items-center justify-between gap-2 lg:col-span-1 lg:justify-end lg:pt-2">
                <span class="text-sm font-medium tabular-nums text-gray-900" x-text="fmt(net(row))"></span>
                <button type="button" @click="remove(i)" class="rounded-md p-1 text-gray-400 hover:bg-red-50 hover:text-red-600" :disabled="rows.length === 1" aria-label="Remove line">
                    <x-fin.icon name="trash" class="h-4 w-4" />
                </button>
            </div>
        </div>
    </template>
    <div class="flex flex-col gap-4 border-t border-gray-100 pt-4 sm:flex-row sm:items-start sm:justify-between">
        <button type="button" @click="add()" class="inline-flex items-center gap-1.5 self-start rounded-lg px-3 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">
            <x-fin.icon name="plus" class="h-4 w-4" /> Add line
        </button>
        <dl class="w-full max-w-xs space-y-1 text-sm sm:ml-auto">
            <div class="flex justify-between"><dt class="text-gray-500">Subtotal</dt><dd class="tabular-nums" x-text="fmt(subtotal())"></dd></div>
            <div class="flex justify-between"><dt class="text-gray-500">VAT</dt><dd class="tabular-nums" x-text="fmt(tax())"></dd></div>
            @if ($mode === 'bill')
                <div class="flex justify-between"><dt class="text-gray-500">Withholding (deducted)</dt><dd class="tabular-nums" x-text="'-' + fmt(withholding())"></dd></div>
            @endif
            <div class="flex justify-between border-t border-gray-200 pt-1 text-base font-semibold"><dt>{{ $mode === 'bill' ? 'Payable' : 'Total' }}</dt><dd class="tabular-nums" x-text="'TZS ' + fmt(total())"></dd></div>
        </dl>
    </div>
</div>
