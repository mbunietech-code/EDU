<x-fin.layout title="Payroll" module="payroll">
    <x-fin.page-head no="10" title="Payroll" subtitle="HR prepares and submits approved payroll. Finance validates, approves, and authorises the payout. HR does not release bank payments.">
        @if (fin_can('finance.payroll.manage'))
            <x-fin.btn icon="upload" type="button" x-data x-on:click="$dispatch('open-modal', 'payroll-import')">Import HR-approved payroll</x-fin.btn>
        @endif
    </x-fin.page-head>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Latest approved run" :value="$latest ? fin_money($latest->employer_cost) : '—'" :hint="$latest ? $latest->name.' · net '.fin_short($latest->net_pay).' · '.$latest->staff_count.' staff' : 'No approved payroll yet'" />
        <x-fin.kpi label="Approved, not yet paid" :value="fin_money($unpaid)" hint="Net pay waiting for payout" :tone="$unpaid > 0 ? 'warn' : 'default'" />
        <x-fin.kpi label="Pending / alerts" :value="$waiting.' with Finance'" hint="Submitted, reviewed or awaiting approval" :tone="$waiting ? 'warn' : 'default'" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-fin.card title="Payroll liabilities" subtitle="Owed now, from the ledger" class="lg:col-span-1">
            <dl class="space-y-2 text-sm">
                @foreach ($liabilities as $label => $amount)
                    <div class="flex justify-between"><dt class="text-gray-600">{{ $label }}</dt><dd class="tabular-nums {{ $amount > 0 ? 'font-medium text-gray-900' : 'text-gray-400' }}">{{ fin_amount($amount) }}</dd></div>
                @endforeach
                <div class="flex justify-between border-t border-gray-100 pt-2 font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ fin_money(array_sum($liabilities)) }}</dd></div>
            </dl>
        </x-fin.card>
        <x-fin.card title="Workflow" class="lg:col-span-2">
            <ol class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-5">
                @foreach ([['HR', 'Prepares and submits the approved run'], ['Finance', 'Checks totals and bank details'], ['Head of Finance', 'Approves: accrual posted'], ['Finance', 'Authorises payout'], ['Finance', 'Pays PAYE, NSSF, SDL, WCF']] as $i => [$who, $what])
                    <li class="rounded-lg border border-gray-200 p-3"><p class="text-xs font-semibold text-indigo-600">{{ $i + 1 }}. {{ $who }}</p><p class="mt-1 text-xs text-gray-600">{{ $what }}</p></li>
                @endforeach
            </ol>
        </x-fin.card>
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['runs' => 'Payroll runs', 'allowances' => 'Allowances', 'deductions' => 'Deductions', 'statutory' => 'Statutory liabilities', 'payments' => 'Payment status']" />
    </div>

    @if ($tab === 'runs')
        <x-fin.card flush>
            @if ($periods->isEmpty())
                <x-fin.empty title="No payroll runs yet" icon="payroll">Runs arrive from HR through the integration API, or upload the HR export here.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Month</th><th>Run</th><th class="num">Staff</th><th>Status</th><th class="num">Gross</th><th class="num">Deductions</th><th class="num">Net pay</th><th class="num">Employer cost</th></tr></thead>
                        <tbody>
                        @foreach ($periods as $p)
                            <tr>
                                <td>{{ $p->period_month->format('M Y') }}</td>
                                <td><a class="fin-link" href="{{ route('fin.payroll.show', $p) }}">{{ $p->name }}</a>@if ($p->hr_reference)<span class="block text-xs text-gray-500">{{ $p->hr_reference }}</span>@endif</td>
                                <td class="num">{{ $p->staff_count }}</td>
                                <td><x-fin.badge :status="$p->status" :label="$p->statusLabel()" /></td>
                                <td class="num">{{ fin_amount($p->gross_pay) }}</td>
                                <td class="num">{{ fin_amount($p->total_deductions) }}</td>
                                <td class="num font-medium">{{ fin_amount($p->net_pay) }}</td>
                                <td class="num">{{ fin_amount($p->employer_cost) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $periods->links() }}</div>
            @endif
        </x-fin.card>
    @elseif (in_array($tab, ['allowances', 'deductions']))
        <x-fin.card :subtitle="$tab === 'allowances' ? 'Pay components on top of basic pay, per run' : 'Employee deductions and employer contributions, per run'" flush>
            @if ($components->isEmpty())
                <x-fin.empty title="No payroll runs yet" icon="payroll" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        @if ($tab === 'allowances')
                            <thead><tr><th>Month</th><th class="num">Basic</th><th class="num">Allowances</th><th class="num">Overtime</th><th class="num">Bonus</th><th class="num">Gross</th></tr></thead>
                            <tbody>@foreach ($components as $p)<tr><td><a class="fin-link" href="{{ route('fin.payroll.show', $p) }}">{{ $p->period_month->format('M Y') }}</a></td><td class="num">{{ fin_amount($p->basic_pay) }}</td><td class="num">{{ fin_amount($p->total_allowances) }}</td><td class="num">{{ fin_amount($p->overtime_pay) }}</td><td class="num">{{ fin_amount($p->bonus_pay) }}</td><td class="num font-medium">{{ fin_amount($p->gross_pay) }}</td></tr>@endforeach</tbody>
                        @else
                            <thead><tr><th>Month</th><th class="num">PAYE</th><th class="num">NSSF (staff)</th><th class="num">Insurance</th><th class="num">Loans</th><th class="num">Other</th><th class="num">NSSF (employer)</th><th class="num">SDL</th><th class="num">WCF</th></tr></thead>
                            <tbody>@foreach ($components as $p)<tr><td><a class="fin-link" href="{{ route('fin.payroll.show', $p) }}">{{ $p->period_month->format('M Y') }}</a></td><td class="num">{{ fin_amount($p->tax_amount) }}</td><td class="num">{{ fin_amount($p->pension_amount) }}</td><td class="num">{{ fin_amount($p->insurance_amount) }}</td><td class="num">{{ fin_amount($p->loan_deductions) }}</td><td class="num">{{ fin_amount($p->other_deductions) }}</td><td class="num">{{ fin_amount($p->nssf_employer) }}</td><td class="num">{{ fin_amount($p->sdl_amount) }}</td><td class="num">{{ fin_amount($p->wcf_amount) }}</td></tr>@endforeach</tbody>
                        @endif
                    </table>
                </div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'statutory')
        <x-fin.card flush>
            @if ($returns->isEmpty())
                <x-fin.empty title="No statutory returns yet" icon="shield">PAYE, NSSF, SDL and WCF returns are created when a payroll run is approved.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Return</th><th>Payroll</th><th>Authority</th><th>Due</th><th>Status</th><th>Reference</th><th class="num">Amount</th>@if (fin_can('finance.payroll.manage'))<th></th>@endif</tr></thead>
                        <tbody>
                        @foreach ($returns as $r)
                            <tr>
                                <td class="font-medium">{{ strtoupper($r->type) }}</td>
                                <td>{{ $r->period?->name }}</td>
                                <td>{{ $r->authority }}</td>
                                <td class="{{ $r->isOverdue() ? 'font-medium text-red-700' : '' }}">{{ fin_date($r->due_date) }}</td>
                                <td><x-fin.badge :status="$r->isOverdue() ? 'overdue' : $r->status" /></td>
                                <td>{{ $r->reference ?? '—' }}</td>
                                <td class="num">{{ fin_amount($r->amount) }}</td>
                                @if (fin_can('finance.payroll.manage'))
                                    <td class="text-right">
                                        @if ($r->status !== 'paid')
                                            <button type="button" class="fin-link text-xs" x-data x-on:click="$dispatch('open-modal', 'stat-{{ $r->id }}')">Record payment</button>
                                            <x-fin.modal name="stat-{{ $r->id }}" title="Pay {{ strtoupper($r->type) }} for {{ $r->period?->name }}">
                                                <form method="POST" action="{{ route('fin.payroll.statutory.pay', $r) }}" class="space-y-4 text-left">
                                                    @csrf
                                                    <p class="text-sm text-gray-600">Amount {{ fin_money($r->amount) }} to {{ $r->authority }}.</p>
                                                    <x-fin.field label="Pay from" name="money_account_id" required :options="$moneyOptions" blank="Choose…" />
                                                    <x-fin.field label="Paid on" name="paid_on" type="date" required :value="today()->toDateString()" />
                                                    <x-fin.field label="Control number / reference" name="reference" />
                                                    <div class="flex justify-end"><x-fin.btn>Record and post</x-fin.btn></div>
                                                </form>
                                            </x-fin.modal>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $returns->links() }}</div>
            @endif
        </x-fin.card>
    @else
        <x-fin.card subtitle="Payment audit: who released which payroll, from where, when" flush>
            @if ($paid->isEmpty())
                <x-fin.empty title="No payroll paid yet" icon="banknotes" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Payroll</th><th>Paid on</th><th>From</th><th>Reference</th><th>Released by</th><th class="num">Net paid</th></tr></thead>
                        <tbody>
                        @foreach ($paid as $p)
                            <tr><td><a class="fin-link" href="{{ route('fin.payroll.show', $p) }}">{{ $p->name }}</a></td><td>{{ $p->paid_at?->format('d M Y') }}</td><td>{{ $p->moneyAccount?->name }}</td><td>{{ $p->payment_reference ?? '—' }}</td><td>{{ \App\Models\User::find($p->paid_by)?->name ?? '—' }}</td><td class="num">{{ fin_amount($p->net_pay) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-fin.card>
    @endif

    @if (fin_can('finance.payroll.manage'))
        <x-fin.modal name="payroll-import" title="Import HR-approved payroll" width="max-w-xl" :show="$errors->has('file') || $errors->has('period_month')">
            <form method="POST" action="{{ route('fin.payroll.import') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <p class="text-sm text-gray-600">Normally HR sends the run through the Finance API. Until the HR system is connected, upload the HR export (JSON or CSV) here. Finance still reviews and approves it.</p>
                <div class="grid grid-cols-2 gap-3">
                    <x-fin.field label="Payroll month" name="period_month" type="month" required :value="today()->format('Y-m')" />
                    <x-fin.field label="HR reference" name="hr_reference" placeholder="e.g. HR-PAY-2026-11" />
                </div>
                <x-fin.field label="HR payroll file" name="file" type="file" required accept=".json,.csv,.txt" />
                <details class="rounded-lg bg-gray-50 p-3 text-xs text-gray-600">
                    <summary class="cursor-pointer font-medium text-gray-700">CSV columns</summary>
                    <p class="mt-2 font-mono">staff_number, staff_name, department_name, position_name, basic_pay, allowances, overtime_pay, bonus_pay, gross_pay, taxable_pay, tax_amount, pension_amount, insurance_amount, loan_deduction, other_deduction, total_deductions, net_pay, nssf_employer, sdl_amount, wcf_amount, payment_channel, bank_name, bank_account_number, mobile_money</p>
                </details>
                <div class="flex justify-end"><x-fin.btn icon="upload">Import</x-fin.btn></div>
            </form>
        </x-fin.modal>
    @endif
</x-fin.layout>
