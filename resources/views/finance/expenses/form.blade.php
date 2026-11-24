<x-fin.layout :title="$expense->exists ? 'Edit expense' : 'Submit expense'" module="expenses" :crumbs="[($expense->exists ? ($expense->number ?? 'Expense') : 'New expense') => null]">
    <x-fin.page-head :title="$expense->exists ? 'Edit expense '.$expense->number : 'Submit expense or claim'" subtitle="Paid expenses post against the money account; staff claims are owed back to the person until reimbursed." />
    <form method="POST" enctype="multipart/form-data" action="{{ $expense->exists ? route('fin.expenses.update', $expense) : route('fin.expenses.store') }}" class="space-y-6"
          x-data="{ mode: @js(old('payment_mode', $expense->payment_mode ?? 'paid')) }">
        @csrf
        @if ($expense->exists) @method('PUT') @endif
        <x-fin.card title="Expense">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-fin.field label="Description" name="label" required maxlength="255" :value="$expense->label" class="sm:col-span-2" placeholder="e.g. Office internet, November" />
                <div class="sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-gray-700">Who paid?</span>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="mode === 'paid' ? 'border-indigo-500 bg-indigo-50/40' : 'border-gray-200'">
                            <input type="radio" name="payment_mode" value="paid" x-model="mode" class="mt-0.5 text-indigo-600">
                            <span><span class="block text-sm font-medium">Company paid</span><span class="text-xs text-gray-500">From a bank, cash or mobile money account</span></span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3" :class="mode === 'claim' ? 'border-indigo-500 bg-indigo-50/40' : 'border-gray-200'">
                            <input type="radio" name="payment_mode" value="claim" x-model="mode" class="mt-0.5 text-indigo-600">
                            <span><span class="block text-sm font-medium">Staff claim</span><span class="text-xs text-gray-500">A staff member paid and should be reimbursed</span></span>
                        </label>
                    </div>
                </div>
                <x-fin.field label="Category" name="expense_category_id" required :options="$categories->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->requires_receipt ? ' (receipt required)' : '')])->all()" blank="Choose…" :value="$expense->expense_category_id" />
                <x-fin.field label="Cost centre" name="finance_department_id" :options="$departments" blank="None" :value="$expense->finance_department_id" />
                <x-fin.field label="Amount before VAT" name="amount" type="number" min="1" required :value="$expense->amount" />
                <x-fin.field label="VAT" name="tax_code_id" :options="$taxCodes->mapWithKeys(fn ($t) => [$t->id => $t->label()])->all()" blank="No VAT" :value="$expense->tax_code_id" />
                <x-fin.field label="Date spent" name="spent_at" type="date" required :value="$expense->spent_at?->toDateString()" />
                <x-fin.field label="Reference / receipt no." name="reference" :value="$expense->reference" />
                <div x-show="mode === 'paid'" class="sm:col-span-2"><x-fin.field label="Paid from" name="money_account_id" :options="$moneyOptions" blank="Choose…" :value="$expense->money_account_id" /></div>
                <div x-show="mode === 'claim'" x-cloak class="sm:col-span-2"><x-fin.field label="Claimant" name="claimant_user_id" :options="$staff" :value="$expense->claimant_user_id ?? auth()->id()" /></div>
                <x-fin.field label="Notes" name="description" type="textarea" :value="$expense->description" class="sm:col-span-2" />
                <x-fin.field label="Receipt" name="receipt" type="file" hint="PDF or photo, up to 5 MB. You can attach more on the expense page." class="sm:col-span-2" />
            </div>
        </x-fin.card>
        <div class="flex flex-wrap justify-end gap-2">
            <x-fin.btn variant="secondary" :href="route('fin.expenses.index')">Cancel</x-fin.btn>
            <x-fin.btn variant="secondary" name="after" value="draft">Save draft</x-fin.btn>
            <x-fin.btn name="after" value="submit" icon="send">Save and send for approval</x-fin.btn>
        </div>
    </form>
</x-fin.layout>
