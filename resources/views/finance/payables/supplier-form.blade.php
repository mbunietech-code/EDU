<form method="POST" action="{{ $action }}" class="space-y-4">
    @csrf
    @if ($supplier) @method('PUT') @endif
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <x-fin.field label="Supplier name" name="name" required maxlength="150" :value="$supplier?->name" class="sm:col-span-2" />
        <x-fin.field label="Contact person" name="contact_person" :value="$supplier?->contact_person" />
        <x-fin.field label="Phone" name="phone" :value="$supplier?->phone" />
        <x-fin.field label="Email" name="email" type="email" :value="$supplier?->email" />
        <x-fin.field label="Payment terms (days)" name="payment_terms_days" type="number" step="1" min="0" required :value="$supplier?->payment_terms_days ?? 30" />
        <x-fin.field label="TIN" name="tin" :value="$supplier?->tin" />
        <x-fin.field label="VRN" name="vrn" :value="$supplier?->vrn" />
        <x-fin.field label="Default expense account" name="default_expense_account_id" :options="$expenseAccounts" blank="None" :value="$supplier?->default_expense_account_id" class="sm:col-span-2" />
        <x-fin.field label="Address" name="address" :value="$supplier?->address" class="sm:col-span-2" />
        @if ($supplier)
            <x-fin.field label="Status" name="status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="$supplier->status" />
        @endif
    </div>
    @unless ($supplier)
        <div class="rounded-lg border border-gray-200 p-4">
            <p class="text-sm font-semibold text-gray-900">Payment details <span class="font-normal text-gray-500">(optional)</span></p>
            <p class="mt-0.5 text-xs text-gray-500">Bank and mobile money details are never saved directly. They go to a second person for approval (maker-checker).</p>
            <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-fin.field label="Bank name" name="bank_name" />
                <x-fin.field label="Account name" name="bank_account_name" />
                <x-fin.field label="Account number" name="bank_account_number" autocomplete="off" />
                <x-fin.field label="Mobile money number" name="mobile_money" autocomplete="off" />
            </div>
        </div>
    @endunless
    <x-fin.field label="Notes" name="notes" type="textarea" :value="$supplier?->notes" />
    <div class="flex justify-end"><x-fin.btn>{{ $supplier ? 'Save changes' : 'Add supplier' }}</x-fin.btn></div>
</form>
