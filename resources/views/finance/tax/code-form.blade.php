<form method="POST" action="{{ $code ? route('fin.tax.codes.update', $code) : route('fin.tax.codes.store') }}" class="grid grid-cols-1 gap-3 text-left sm:grid-cols-2">
    @csrf
    @if ($code) @method('PUT') @endif
    <x-fin.field label="Code" name="code" required :value="$code?->code" />
    <x-fin.field label="Name" name="name" required :value="$code?->name" />
    <x-fin.field label="Kind" name="kind" required :options="\App\Finance\Models\TaxCode::KINDS" :value="$code?->kind" />
    <x-fin.field label="Rate (%)" name="rate" type="number" step="0.0001" min="0" max="100" required :value="$code?->rate" />
    <x-fin.field label="Applies to" name="applies_to" required :options="['both' => 'Sales and purchases', 'sales' => 'Sales', 'purchases' => 'Purchases']" :value="$code?->applies_to" />
    <x-fin.field label="Ledger account" name="gl_account_id" :options="$liabilityAccounts ?? []" blank="Default VAT / WHT account" :value="$code?->gl_account_id" />
    <x-fin.field label="Notes" name="notes" :value="$code?->notes" class="sm:col-span-2" />
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($code?->is_active ?? true) class="rounded border-gray-300 text-indigo-600"> Active</label>
    <div class="flex justify-end sm:col-span-1"><x-fin.btn>{{ $code ? 'Save' : 'Add code' }}</x-fin.btn></div>
</form>
