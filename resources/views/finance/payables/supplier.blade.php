<x-fin.layout :title="$supplier->name" module="payables" :crumbs="['Suppliers' => route('fin.payables.index', ['tab' => 'suppliers']), $supplier->name => null]">
    <x-fin.page-head :title="$supplier->name" :subtitle="$supplier->code.($supplier->tin ? ' · TIN '.$supplier->tin : '').' · '.$supplier->payment_terms_days.'-day terms'">
        <x-fin.badge :status="$supplier->status" />
        @if (fin_can('finance.prepare'))
            <x-fin.btn variant="secondary" icon="pencil" type="button" x-data x-on:click="$dispatch('open-modal', 'supplier-edit')">Edit</x-fin.btn>
            <x-fin.btn variant="secondary" icon="lock" type="button" x-data x-on:click="$dispatch('open-modal', 'bank-change')">Change payment details</x-fin.btn>
            <x-fin.btn icon="plus" :href="route('fin.payables.bills.create', ['supplier' => $supplier->id])">Record bill</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Owed now" :value="fin_money($supplier->outstanding())" />
        <x-fin.kpi label="Bills" :value="$bills->count()" :hint="$bills->where('status', 'pending_approval')->count().' awaiting approval'" />
        <x-fin.kpi label="Paid to date" :value="fin_money($statement->sum('paid'))" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-fin.card title="Vendor statement" subtitle="Approved bills and payments with running balance" class="lg:col-span-2" flush>
            @if ($statement->isEmpty())
                <x-fin.empty title="No approved bills yet" icon="document" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Date</th><th>Document</th><th>Details</th><th class="num">Billed</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead>
                        <tbody>
                        @foreach ($statement as $r)
                            <tr>
                                <td>{{ fin_date($r['date']) }}</td>
                                <td><a class="fin-link" href="{{ $r['url'] }}">{{ $r['doc'] }}</a></td>
                                <td>{{ $r['text'] }}</td>
                                <td class="num">{{ $r['charge'] ? fin_amount($r['charge']) : '' }}</td>
                                <td class="num">{{ $r['paid'] ? fin_amount($r['paid']) : '' }}</td>
                                <td class="num font-medium">{{ fin_amount($r['balance']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>

        <div class="space-y-6">
            <x-fin.card title="Profile">
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-xs text-gray-500">Contact</dt><dd>{{ $supplier->contact_person ?? '—' }} · {{ $supplier->phone ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Email</dt><dd>{{ $supplier->email ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">VRN</dt><dd>{{ $supplier->vrn ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Address</dt><dd>{{ $supplier->address ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Default expense account</dt><dd>{{ $supplier->defaultExpenseAccount?->label() ?? '—' }}</dd></div>
                </dl>
            </x-fin.card>
            <x-fin.card title="Approved payment details">
                <dl class="space-y-3 text-sm">
                    <div><dt class="text-xs text-gray-500">Bank</dt><dd>{{ $supplier->bank_name ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Account</dt><dd>{{ $supplier->bank_account_name ?? '—' }} · {{ $supplier->maskedBankAccount() }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Mobile money</dt><dd>{{ $supplier->mobile_money ? '••••'.substr($supplier->mobile_money, -4) : '—' }}</dd></div>
                </dl>
                @if ($supplier->bankChanges->isNotEmpty())
                    <p class="mt-4 text-xs font-semibold uppercase tracking-wider text-gray-500">Change history</p>
                    <ul class="mt-2 space-y-2">
                        @foreach ($supplier->bankChanges as $c)
                            <li class="flex items-center justify-between gap-2 text-xs">
                                <span>{{ $c->created_at->format('d M Y') }} · {{ $c->requester?->name }}</span>
                                @if ($p = $c->pendingApproval())<a href="{{ route('fin.approvals.show', $p) }}"><x-fin.badge :status="$c->status" /></a>@else<x-fin.badge :status="$c->status" />@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-fin.card>
        </div>
    </div>

    @if (fin_can('finance.prepare'))
        <x-fin.modal name="supplier-edit" title="Edit supplier" width="max-w-2xl">
            @include('finance.payables.supplier-form', ['action' => route('fin.payables.suppliers.update', $supplier), 'supplier' => $supplier])
        </x-fin.modal>
        <x-fin.modal name="bank-change" title="Change payment details" :show="$errors->has('bank_change_reason')">
            <form method="POST" action="{{ route('fin.payables.suppliers.bank', $supplier) }}" class="space-y-4">
                @csrf
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Changes to supplier bank details are a common fraud route. The new details apply only after someone else approves them.</p>
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Bank name" name="bank_name" />
                    <x-fin.field label="Account name" name="bank_account_name" />
                    <x-fin.field label="Account number" name="bank_account_number" autocomplete="off" />
                    <x-fin.field label="Mobile money" name="mobile_money" autocomplete="off" />
                </div>
                <x-fin.field label="Reason and how it was confirmed" name="bank_change_reason" type="textarea" required placeholder="e.g. Supplier letter dated …, confirmed by phone call to known number" />
                <div class="flex justify-end"><x-fin.btn>Send for approval</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
