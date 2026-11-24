<x-hr.layout title="Payslip" module="payroll" :crumbs="['Payslip' => null]">
    <x-hr.page-head :title="'Payslip · '.$item->period->name" :subtitle="$item->staff_name.' · '.$item->staff_number">
        <x-hr.btn variant="secondary" icon="printer" type="button" onclick="window.print()">Print</x-hr.btn>
    </x-hr.page-head>
    <div class="mx-auto max-w-2xl rounded-xl border border-gray-200 bg-white p-6">
        <div class="flex justify-between border-b border-gray-100 pb-4"><div><p class="text-lg font-bold text-indigo-600">MbunieHub</p><p class="text-xs text-gray-500">Payslip · {{ $item->period->period_month->format('F Y') }}</p></div><div class="text-right text-sm"><p class="font-semibold">{{ $item->staff_name }}</p><p class="text-gray-500">{{ $item->position_name }} · {{ $item->department_name }}</p></div></div>
        <div class="mt-4 grid grid-cols-2 gap-8 text-sm">
            <dl class="space-y-1.5"><p class="font-semibold">Earnings</p>
                @foreach (['Basic pay' => 'basic_pay', 'Allowances' => 'allowances', 'Overtime' => 'overtime_pay', 'Bonus' => 'bonus_pay'] as $l => $k)<div class="flex justify-between"><dt class="text-gray-500">{{ $l }}</dt><dd class="tabular-nums">{{ number_format($item->$k) }}</dd></div>@endforeach
                <div class="flex justify-between border-t border-gray-100 pt-1.5 font-semibold"><dt>Gross</dt><dd class="tabular-nums">{{ number_format($item->gross_pay) }}</dd></div></dl>
            <dl class="space-y-1.5"><p class="font-semibold">Deductions</p>
                @foreach (['PAYE' => 'tax_amount', 'NSSF (employee)' => 'pension_amount', 'Loan' => 'loan_deduction', 'Other' => 'other_deduction'] as $l => $k)<div class="flex justify-between"><dt class="text-gray-500">{{ $l }}</dt><dd class="tabular-nums">{{ number_format($item->$k) }}</dd></div>@endforeach
                <div class="flex justify-between border-t border-gray-100 pt-1.5 font-semibold"><dt>Total</dt><dd class="tabular-nums">{{ number_format($item->total_deductions) }}</dd></div></dl>
        </div>
        <div class="mt-6 flex justify-between rounded-lg bg-indigo-50 px-4 py-3 text-base font-bold text-indigo-900"><span>Net pay (TZS)</span><span class="tabular-nums">{{ number_format($item->net_pay) }}</span></div>
        <p class="mt-4 text-xs text-gray-500">Paid to {{ $item->bank_name ?? ($item->mobile_money ? 'mobile money' : '—') }} {{ $item->bank_account_number ? '••••'.substr($item->bank_account_number, -4) : '' }}. Employer also pays NSSF {{ number_format($item->nssf_employer) }}, SDL {{ number_format($item->sdl_amount) }}, WCF {{ number_format($item->wcf_amount) }}.</p>
    </div>
</x-hr.layout>
