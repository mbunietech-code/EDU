<x-fin.layout title="Tax & compliance" module="tax">
    <x-fin.page-head no="14" title="Tax & compliance" subtitle="Tanzania-ready, configurable: tax codes, VAT where applicable, withholding, statutory payroll obligations and deadlines.">
        @if (fin_can('finance.tax.manage'))
            <x-fin.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'obligation-new')">Prepare schedule</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Open obligations" :value="$calendar->count()" hint="Tax and statutory items not yet paid" />
        <x-fin.kpi label="Filed this year" :value="$filed" hint="With filing reference recorded" />
        <x-fin.kpi label="Pending / alerts" :value="$dueSoon.' due within 14 days'" :tone="$dueSoon ? 'bad' : 'default'" />
    </div>
    <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">Rates and due dates are settings, not legal advice. Confirm Tanzania tax and statutory rules with a qualified local accountant before production use (blueprint p.23 rule 04). Filing happens on the TRA / NSSF / WCF portals; this module keeps the schedule, approval and evidence.</p>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['calendar' => 'Due-date calendar', 'obligations' => 'Tax register', 'register' => 'VAT detail', 'withholding' => 'Withholding', 'codes' => 'Tax codes']" />
    </div>

    @if ($tab === 'calendar')
        <x-fin.card flush>
            @if ($calendar->isEmpty())
                <x-fin.empty title="No open deadlines" icon="calendar">Statutory returns appear when payroll is approved; create VAT and other schedules with “Prepare schedule”.</x-fin.empty>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($calendar as $c)
                        <li><a href="{{ $c['url'] }}" class="flex items-center gap-4 px-5 py-3 hover:bg-gray-50">
                            <span class="w-16 shrink-0 rounded-lg border {{ $c['status'] === 'overdue' ? 'border-red-200 bg-red-50 text-red-700' : 'border-gray-200 text-gray-700' }} py-1 text-center">
                                <span class="block text-[11px] font-semibold uppercase">{{ $c['date']->format('M') }}</span><span class="block text-lg font-bold leading-tight">{{ $c['date']->format('d') }}</span>
                            </span>
                            <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium text-gray-900">{{ $c['title'] }}</span><span class="text-xs text-gray-500">{{ $c['date']->diffForHumans() }}</span></span>
                            <span class="text-sm font-semibold tabular-nums">{{ fin_amount($c['amount']) }}</span>
                            <x-fin.badge :status="$c['status']" />
                        </a></li>
                    @endforeach
                </ul>
            @endif
        </x-fin.card>
    @elseif ($tab === 'obligations')
        <x-fin.card flush>
            @if ($obligations->isEmpty())
                <x-fin.empty title="No tax schedules yet" icon="shield" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Obligation</th><th>Authority</th><th>Period</th><th>Due</th><th>Prepared by</th><th>Status</th><th>Filing ref.</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($obligations as $o)
                            <tr><td><a class="fin-link" href="{{ route('fin.tax.show', $o) }}">{{ \App\Finance\Models\TaxObligation::TYPES[$o->tax_type] ?? $o->tax_type }}</a></td><td>{{ $o->authority }}</td><td>{{ $o->period_label }}</td><td class="{{ $o->isOverdue() ? 'text-red-700' : '' }}">{{ fin_date($o->due_date) }}</td><td>{{ $o->preparer?->name ?? '—' }}</td><td><x-fin.badge :status="$o->isOverdue() ? 'overdue' : $o->status" /></td><td>{{ $o->filing_reference ?? '—' }}</td><td class="num">{{ fin_amount($o->amount) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>
    @elseif (in_array($tab, ['register', 'withholding']))
        <form method="GET" class="fin-filter">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
            <input type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
            <x-fin.btn variant="secondary" icon="filter">Apply</x-fin.btn>
        </form>
        @if ($tab === 'register')
            <div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-fin.kpi label="Output VAT (sales)" :value="fin_money($register['output_vat'])" />
                <x-fin.kpi label="Input VAT (purchases)" :value="fin_money($register['input_vat'])" />
                <x-fin.kpi label="Net VAT" :value="fin_money($register['output_vat'] - $register['input_vat'])" :hint="($register['output_vat'] - $register['input_vat']) >= 0 ? 'Payable to TRA' : 'Refundable / carry forward'" />
            </div>
            <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                @foreach (['sales' => 'Sales (output VAT)', 'purchases' => 'Purchases (input VAT)'] as $k => $label)
                    <x-fin.card :title="$label" flush>
                        @if ($register[$k]->isEmpty())
                            <x-fin.empty title="No VAT lines in this period" icon="document" />
                        @else
                            <div class="fin-scroll"><table class="fin-table">
                                <thead><tr><th>Date</th><th>Document</th><th>Description</th><th class="num">Net</th><th class="num">VAT</th></tr></thead>
                                <tbody>@foreach ($register[$k] as $l)<tr><td>{{ fin_date($l->doc_date) }}</td><td>{{ $l->doc_number }}</td><td class="max-w-[14rem] truncate">{{ $l->description }}</td><td class="num">{{ fin_amount($l->line_total) }}</td><td class="num">{{ fin_amount($l->tax_amount) }}</td></tr>@endforeach</tbody>
                            </table></div>
                        @endif
                    </x-fin.card>
                @endforeach
            </div>
        @else
            <x-fin.card :title="'Withholding tax held: '.fin_money($register['withholding'])" subtitle="Deducted from supplier bills; pay to TRA with the withholding return" flush>
                @php $wht = $register['purchases']->filter(fn ($l) => (float) $l->withholding_amount > 0); @endphp
                @if ($wht->isEmpty())
                    <x-fin.empty title="No withholding in this period" icon="document" />
                @else
                    <div class="fin-scroll"><table class="fin-table">
                        <thead><tr><th>Date</th><th>Bill</th><th>Description</th><th class="num">Net</th><th class="num">Withheld</th></tr></thead>
                        <tbody>@foreach ($wht as $l)<tr><td>{{ fin_date($l->doc_date) }}</td><td>{{ $l->doc_number }}</td><td class="max-w-xs truncate">{{ $l->description }}</td><td class="num">{{ fin_amount($l->line_total) }}</td><td class="num">{{ fin_amount($l->withholding_amount) }}</td></tr>@endforeach</tbody>
                    </table></div>
                @endif
            </x-fin.card>
        @endif
    @else
        <x-fin.card title="Tax codes" subtitle="Changing a rate affects new documents only." flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Code</th><th>Name</th><th>Kind</th><th>Applies to</th><th class="num">Rate</th><th>Account</th><th>Status</th>@if (fin_can('finance.settings.manage'))<th></th>@endif</tr></thead>
                    <tbody>
                    @foreach ($codes as $c)
                        <tr>
                            <td class="font-medium">{{ $c->code }}</td><td>{{ $c->name }}<span class="block max-w-xs truncate text-xs text-gray-500">{{ $c->notes }}</span></td><td>{{ \App\Finance\Models\TaxCode::KINDS[$c->kind] }}</td><td>{{ ucfirst($c->applies_to) }}</td><td class="num">{{ rtrim(rtrim(number_format($c->rate, 4), '0'), '.') }}%</td><td class="text-xs">{{ $c->account?->label() ?? 'Default' }}</td><td><x-fin.badge :status="$c->is_active ? 'active' : 'inactive'" /></td>
                            @if (fin_can('finance.settings.manage'))
                                <td class="text-right">
                                    <button type="button" class="fin-link text-xs" x-data x-on:click="$dispatch('open-modal', 'code-{{ $c->id }}')">Edit</button>
                                    <x-fin.modal name="code-{{ $c->id }}" title="Edit tax code {{ $c->code }}">@include('finance.tax.code-form', ['code' => $c])</x-fin.modal>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (fin_can('finance.settings.manage'))
                <div class="border-t border-gray-100 p-5"><p class="mb-3 text-sm font-semibold">Add tax code</p>@include('finance.tax.code-form', ['code' => null])</div>
            @endif
        </x-fin.card>
    @endif

    @if (fin_can('finance.tax.manage'))
        <x-fin.modal name="obligation-new" title="Prepare tax schedule" :show="$errors->has('tax_type')">
            <form method="POST" action="{{ route('fin.tax.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Tax" name="tax_type" required :options="\App\Finance\Models\TaxObligation::TYPES" />
                    <x-fin.field label="Authority" name="authority" required value="TRA" />
                    <x-fin.field label="Period (month)" name="period_month" type="month" required :value="today()->subMonthNoOverflow()->format('Y-m')" />
                    <x-fin.field label="Due date" name="due_date" type="date" required :value="today()->startOfMonth()->addDays(19)->toDateString()" />
                </div>
                <x-fin.field label="Notes" name="notes" type="textarea" />
                <p class="text-xs text-gray-500">The amount is suggested from the ledger for that month; you confirm it when preparing.</p>
                <div class="flex justify-end"><x-fin.btn>Create</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
