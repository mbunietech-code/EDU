<x-hr.layout title="My payslips" module="payroll">
    <x-hr.page-head no="11" title="My payslips" subtitle="Payslips appear once HR has submitted the month's payroll to Finance." />
    <x-hr.card flush>
        @forelse ($items as $i)
            <a href="{{ route('hr.payroll.payslip', $i) }}" class="flex justify-between border-b border-gray-100 px-5 py-4 text-sm last:border-0 hover:bg-gray-50"><span class="font-medium">{{ $i->period->name }}</span><span class="tabular-nums">Net {{ hr_money($i->net_pay) }}</span></a>
        @empty
            <x-hr.empty title="No payslips yet" icon="payroll" />
        @endforelse
    </x-hr.card>
</x-hr.layout>
