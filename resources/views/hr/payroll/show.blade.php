<x-hr.layout :title="$period->name" module="payroll" :crumbs="[$period->name => null]">
    <x-hr.page-head :title="$period->name.' · v'.$period->hr_version" :subtitle="$period->staff_count.' people · status '.str_replace('_', ' ', $period->status)">
        @if ($canSalary)<x-hr.btn variant="secondary" icon="download" :href="route('hr.payroll.export', $period)">Export</x-hr.btn>@endif
        @if ($editable)
            <form method="POST" action="{{ route('hr.payroll.draft') }}">@csrf<input type="hidden" name="month" value="{{ $period->period_month->format('Y-m') }}"><x-hr.btn variant="secondary" icon="refresh" data-confirm="Rebuild this draft from current salaries and approved overtime? Manual line edits are lost.">Recalculate</x-hr.btn></form>
            <form method="POST" action="{{ route('hr.payroll.submit', $period) }}">@csrf<x-hr.btn icon="send">Validate and send for HR approval</x-hr.btn></form>
        @elseif ($period->status === 'hr_approved')
            <form method="POST" action="{{ route('hr.payroll.finance', $period) }}" data-confirm="Submit to Finance? The run is locked after this.">@csrf<x-hr.btn variant="success" icon="send">Submit to Finance</x-hr.btn></form>
        @elseif (! in_array($period->status, ['hr_pending', 'draft']))
            <form method="POST" action="{{ route('hr.payroll.refresh', $period) }}">@csrf<x-hr.btn variant="secondary" icon="refresh">Check Finance status</x-hr.btn></form>
        @endif
    </x-hr.page-head>
    <ol class="mb-6 flex flex-wrap items-center gap-2 text-xs">
        @foreach (['draft' => 'HR draft', 'hr_pending' => 'HR approval', 'hr_approved' => 'Approved', 'submitted' => 'Finance verification', 'paid' => 'Paid'] as $k => $l)
            @php $order = array_keys(['draft' => 1, 'hr_pending' => 1, 'hr_approved' => 1, 'submitted' => 1, 'paid' => 1]); $cur = array_search(in_array($period->status, ['reviewed', 'pending_approval', 'approved']) ? 'submitted' : ($period->status === 'returned' ? 'draft' : $period->status), $order); @endphp
            <li class="flex items-center gap-2"><span class="rounded-full px-3 py-1 font-medium {{ $cur !== false && array_search($k, $order) <= $cur ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-500' }}">{{ $l }}</span>@if (! $loop->last)<x-hr.icon name="chevron-right" class="h-3 w-3 text-gray-300" />@endif</li>
        @endforeach
    </ol>
    @if ($period->return_reason)<div class="mb-4 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800">Returned: {{ $period->return_reason }}</div>@endif
    @if ($issues && $editable)<div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><p class="font-semibold">Fix before approval:</p><ul class="list-disc pl-5">@foreach (array_slice($issues, 0, 8) as $i)<li>{{ $i }}</li>@endforeach</ul></div>@endif
    @if ($period->finance_sync_message)<p class="mb-4 text-xs text-gray-500">Finance: {{ $period->finance_sync_message }}</p>@endif
    @if (! $canSalary)
        <x-hr.card><x-hr.empty title="Pay detail is restricted" icon="lock">You can prepare and submit, but salary lines need explicit salary access.</x-hr.empty></x-hr.card>
    @else
        <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-hr.kpi label="Gross" :value="hr_money($period->gross_pay)" /><x-hr.kpi label="PAYE" :value="hr_money($period->tax_amount)" />
            <x-hr.kpi label="Net pay" :value="hr_money($period->net_pay)" /><x-hr.kpi label="Employer cost" :value="hr_money($period->employer_cost)" :hint="'NSSF/SDL/WCF '.hr_money((float) $period->nssf_employer + (float) $period->sdl_amount + (float) $period->wcf_amount)" />
        </div>
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Pay ID</th><th>Person</th><th class="num">Basic</th><th class="num">Allow.</th><th class="num">OT</th><th class="num">Bonus</th><th class="num">Gross</th><th class="num">PAYE</th><th class="num">NSSF</th><th class="num">Other</th><th class="num">Net</th><th></th></tr></thead><tbody>
                @foreach ($period->items as $i)
                    <tr>
                        <td class="text-gray-500">PAY-{{ str_pad($i->id, 3, '0', STR_PAD_LEFT) }}</td><td>{{ $i->staff_name }}<span class="block text-xs text-gray-500">{{ $i->department_name }}</span></td>
                        <td class="num">{{ number_format($i->basic_pay) }}</td><td class="num">{{ number_format($i->allowances) }}</td><td class="num">{{ number_format($i->overtime_pay) }}</td><td class="num">{{ number_format($i->bonus_pay) }}</td>
                        <td class="num">{{ number_format($i->gross_pay) }}</td><td class="num">{{ number_format($i->tax_amount) }}</td><td class="num">{{ number_format($i->pension_amount) }}</td><td class="num">{{ number_format((float) $i->loan_deduction + (float) $i->other_deduction) }}</td>
                        <td class="num font-semibold">{{ number_format($i->net_pay) }}</td>
                        <td class="text-right" x-data>
                            <a class="fin-link text-xs" href="{{ route('hr.payroll.payslip', $i) }}">Payslip</a>
                            @if ($editable)
                                <button type="button" class="fin-link ml-2 text-xs" x-on:click="$dispatch('open-modal', 'adj-{{ $i->id }}')">Adjust</button>
                                <x-hr.modal name="adj-{{ $i->id }}" title="Adjust {{ $i->staff_name }}">
                                    <form method="POST" action="{{ route('hr.payroll.adjust', $i) }}" class="space-y-4 text-left">@csrf
                                        <x-hr.field label="Bonus" name="bonus_pay" type="number" min="0" :value="$i->bonus_pay" />
                                        <x-hr.field label="Loan deduction" name="loan_deduction" type="number" min="0" :value="$i->loan_deduction" />
                                        <x-hr.field label="Other deduction" name="other_deduction" type="number" min="0" :value="$i->other_deduction" />
                                        <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
                                </x-hr.modal>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody></table></div>
        </x-hr.card>
    @endif
    @if ($approvals->isNotEmpty())
        <x-hr.card title="Approval history" class="mt-6" flush>
            @foreach ($approvals as $a)<div class="flex justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span>{{ $a->created_at->format('d M H:i') }} · {{ $a->comment }}</span><x-hr.badge :status="$a->status" /></div>@endforeach
        </x-hr.card>
    @endif
    <p class="mt-4 text-xs text-gray-500">PAYE bands, NSSF, SDL and WCF rates come from HR Settings and are starting values: confirm with TRA / NSSF / WCF before production.</p>
</x-hr.layout>
