<x-fin.layout :title="$period->name" module="payroll" :crumbs="[$period->name => null]">
    <x-fin.page-head :title="$period->name" :subtitle="'From HR'.($period->hr_reference ? ' · '.$period->hr_reference : '').($period->hr_submitted_at ? ' · submitted '.$period->hr_submitted_at->format('d M Y H:i') : '')">
        <x-fin.badge :status="$period->status" :label="$period->statusLabel()" />
        @if (fin_can('finance.payroll.manage'))
            @if ($period->status === 'submitted')
                <form method="POST" action="{{ route('fin.payroll.review', $period) }}">@csrf<x-fin.btn icon="tick">Mark reviewed</x-fin.btn></form>
            @endif
            @if ($period->status === 'reviewed')
                <form method="POST" action="{{ route('fin.payroll.submit', $period) }}">@csrf<x-fin.btn icon="send">Send for approval</x-fin.btn></form>
            @endif
            @if (in_array($period->status, ['submitted', 'reviewed']))
                <x-fin.btn variant="secondary" icon="return" type="button" x-data x-on:click="$dispatch('open-modal', 'return-hr')">Return to HR</x-fin.btn>
            @endif
        @endif
    </x-fin.page-head>

    @if ($period->status === 'returned' && $period->return_reason)
        <div class="mb-6 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800">Returned to HR: {{ $period->return_reason }}</div>
    @endif
    @if ($issues)
        <div class="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-semibold">Checks found {{ count($issues) }} problem(s). Return to HR or fix before approval:</p>
            <ul class="mt-1 list-disc pl-5">@foreach (array_slice($issues, 0, 8) as $i)<li>{{ $i }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-fin.kpi label="Gross pay" :value="fin_short($period->gross_pay)" :hint="$period->staff_count.' staff'" />
        <x-fin.kpi label="Deductions" :value="fin_short($period->total_deductions)" :hint="'PAYE '.fin_short($period->tax_amount)" />
        <x-fin.kpi label="Net pay" :value="fin_short($period->net_pay)" />
        <x-fin.kpi label="Employer cost" :value="fin_short($period->employer_cost)" :hint="'NSSF/SDL/WCF '.fin_short($period->employerStatutory())" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-fin.card title="Staff lines" subtitle="Bank details are masked. Totals are recalculated from these lines." flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Staff</th><th>Department</th><th class="num">Gross</th><th class="num">PAYE</th><th class="num">NSSF</th><th class="num">Other ded.</th><th class="num">Net</th><th>Pay to</th></tr></thead>
                        <tbody>
                        @foreach ($period->items as $i)
                            <tr>
                                <td>{{ $i->staff_name }}<span class="block text-xs text-gray-500">{{ $i->staff_number }} · {{ $i->position_name }}</span></td>
                                <td>{{ $i->department_name ?? '—' }}</td>
                                <td class="num">{{ fin_amount($i->gross_pay) }}</td>
                                <td class="num">{{ fin_amount($i->tax_amount) }}</td>
                                <td class="num">{{ fin_amount($i->pension_amount) }}</td>
                                <td class="num">{{ fin_amount((float) $i->insurance_amount + (float) $i->loan_deduction + (float) $i->other_deduction) }}</td>
                                <td class="num font-medium">{{ fin_amount($i->net_pay) }}</td>
                                <td class="text-xs text-gray-600">{{ $i->bank_name ?? ($i->mobile_money ? 'Mobile money' : '—') }} {{ $i->maskedAccount() }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><td colspan="2">Totals</td><td class="num">{{ fin_amount($period->gross_pay) }}</td><td class="num">{{ fin_amount($period->tax_amount) }}</td><td class="num">{{ fin_amount($period->pension_amount) }}</td><td class="num">{{ fin_amount((float) $period->insurance_amount + (float) $period->loan_deductions + (float) $period->other_deductions) }}</td><td class="num">{{ fin_amount($period->net_pay) }}</td><td></td></tr></tfoot>
                    </table>
                </div>
            </x-fin.card>

            @if ($period->status === 'approved' && fin_can('finance.payroll.manage'))
                <x-fin.card title="Authorise payout" subtitle="Posts net pay out of the chosen account. The transfer itself happens in the bank or mobile money app.">
                    <form method="POST" action="{{ route('fin.payroll.pay', $period) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4 sm:items-end">
                        @csrf
                        <x-fin.field label="Pay from" name="money_account_id" required :options="$moneyOptions" blank="Choose…" />
                        <x-fin.field label="Paid on" name="paid_on" type="date" required :value="today()->toDateString()" />
                        <x-fin.field label="Bank batch reference" name="reference" />
                        <x-fin.btn variant="success" icon="banknotes" data-confirm="Authorise payout of {{ fin_money($period->net_pay) }}?">Authorise payout</x-fin.btn>
                    </form>
                </x-fin.card>
            @endif

            @if ($period->statutoryReturns->isNotEmpty())
                <x-fin.card title="Statutory obligations from this run" flush>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @foreach ($period->statutoryReturns as $r)
                            <li class="flex items-center justify-between px-5 py-3"><span>{{ strtoupper($r->type) }} · {{ $r->authority }} · due {{ fin_date($r->due_date) }}</span><span class="flex items-center gap-2 tabular-nums">{{ fin_amount($r->amount) }} <x-fin.badge :status="$r->isOverdue() ? 'overdue' : $r->status" /></span></li>
                        @endforeach
                    </ul>
                </x-fin.card>
            @endif

            @if ($period->journal)
                <x-fin.card title="Payroll accrual posting" :subtitle="$period->journal->number" flush>
                    @include('finance.partials.journal-lines', ['lines' => $period->journal->lines])
                </x-fin.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-fin.approval-panel :doc="$period" />
            <x-fin.card title="Trail">
                <ul class="space-y-2 text-xs text-gray-600">
                    <li>Submitted by HR: {{ $period->submitter?->name ?? 'HR system' }} {{ $period->hr_submitted_at?->format('d M Y H:i') }}</li>
                    <li>Reviewed by: {{ $period->reviewer?->name ?? '—' }} {{ $period->reviewed_at?->format('d M Y H:i') }}</li>
                    <li>Approved: {{ $period->approved_at?->format('d M Y H:i') ?? '—' }}</li>
                    <li>Paid: {{ $period->paid_at?->format('d M Y H:i') ?? '—' }} {{ $period->payment_reference }}</li>
                </ul>
            </x-fin.card>
        </div>
    </div>

    <x-fin.modal name="return-hr" title="Return payroll to HR">
        <form method="POST" action="{{ route('fin.payroll.return', $period) }}" class="space-y-4">
            @csrf
            <x-fin.field label="What HR must fix" name="reason" type="textarea" required />
            <div class="flex justify-end"><x-fin.btn variant="secondary" icon="return">Return to HR</x-fin.btn></div>
        </form>
    </x-fin.modal>
</x-fin.layout>
