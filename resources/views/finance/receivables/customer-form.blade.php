<form method="POST" action="{{ $action }}" class="space-y-4">
    @csrf
    @if ($customer) @method('PUT') @endif
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <x-fin.field label="Customer name" name="name" required maxlength="150" :value="$customer?->name" class="sm:col-span-2" />
        <x-fin.field label="Type" name="type" required :options="['individual' => 'Individual', 'organisation' => 'Organisation']" :value="$customer?->type" />
        <x-fin.field label="Payment terms (days)" name="payment_terms_days" type="number" step="1" min="0" required :value="$customer?->payment_terms_days ?? 14" />
        <x-fin.field label="Email" name="email" type="email" :value="$customer?->email" />
        <x-fin.field label="Phone" name="phone" :value="$customer?->phone" />
        <x-fin.field label="TIN" name="tin" :value="$customer?->tin" />
        <x-fin.field label="Credit limit" name="credit_limit" type="number" min="0" :value="$customer?->credit_limit" />
        <x-fin.field label="Address" name="address" :value="$customer?->address" class="sm:col-span-2" />
        <x-fin.field label="Link to main-site member (email)" name="member_email" type="email" :value="$customer?->user?->email" hint="Optional. Connects the customer to their MbunieHub account." class="sm:col-span-2" />
        @if ($customer)<x-fin.field label="Status" name="status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :value="$customer->status" />@endif
    </div>
    <x-fin.field label="Notes" name="notes" type="textarea" :value="$customer?->notes" />
    <div class="flex justify-end"><x-fin.btn>{{ $customer ? 'Save changes' : 'Add customer' }}</x-fin.btn></div>
</form>
