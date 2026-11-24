<form method="POST" action="{{ $rule ? route('fin.approvals.rules.update', $rule) : route('fin.approvals.rules.store') }}" class="grid grid-cols-1 gap-3 text-left sm:grid-cols-2">
    @csrf
    @if ($rule) @method('PUT') @endif
    <x-fin.field label="Document" name="document_type" required :options="['*' => 'All documents'] + config('finance.documents')" :value="$rule?->document_type" />
    <x-fin.field label="Approved by" name="approver_permission" required :options="['finance.approve' => 'finance.approve (Head of Finance)', 'finance.payroll.manage' => 'finance.payroll.manage', 'finance.settings.manage' => 'finance.settings.manage', 'auto' => 'Automatic (small amounts only)']" :value="$rule?->approver_permission" />
    <x-fin.field label="From amount" name="min_amount" type="number" min="0" required :value="$rule?->min_amount ?? 0" />
    <x-fin.field label="Up to amount" name="max_amount" type="number" min="0" :value="$rule?->max_amount" hint="Empty = no upper limit" />
    <x-fin.field label="Notes" name="notes" :value="$rule?->notes" class="sm:col-span-2" />
    @if ($rule)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($rule->is_active) class="rounded border-gray-300 text-indigo-600"> Active</label>@endif
    <div class="flex justify-end {{ $rule ? '' : 'sm:col-span-2' }}"><x-fin.btn>{{ $rule ? 'Save rule' : 'Add rule' }}</x-fin.btn></div>
</form>
