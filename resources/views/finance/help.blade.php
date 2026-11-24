<x-fin.layout title="Help">
    <x-fin.page-head title="How Finance works" subtitle="Request → accountant review → Head of Finance approval → posting to the ledger → payment / collection → reconciliation & reports." />
    <div class="mb-6 overflow-x-auto">
        <ol class="flex min-w-max items-center gap-2 text-sm">
            @foreach (['Request / invoice', 'Accountant review', 'Head of Finance approval', 'Posting to general ledger', 'Payment / collection', 'Reconciliation & reports'] as $i => $step)
                <li class="flex items-center gap-2">
                    <span class="rounded-lg border border-gray-200 bg-white px-3 py-2 font-medium text-gray-800"><span class="mr-1 text-indigo-600">{{ $i + 1 }}.</span>{{ $step }}</span>
                    @if (! $loop->last)<x-fin.icon name="chevron-right" class="h-4 w-4 text-gray-400" />@endif
                </li>
            @endforeach
        </ol>
    </div>
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        @foreach ([
            ['Roles', 'Head of Finance approves and closes periods. Accountants prepare, reconcile and report but never approve their own payments. Executive viewers see summaries only, without payroll detail.'],
            ['One ledger', 'Every approved document posts a balanced double-entry journal. Profit, balances and reports are calculated from the ledger, never typed in.'],
            ['Corrections', 'Posted entries are never edited or deleted. Reverse them with a reason; the original and the reversal stay linked in the audit trail.'],
            ['Period locks', 'A closed period rejects new postings. Reopening needs the period-close permission and a reason, and is logged as a control exception.'],
            ['Payroll boundary', 'HR prepares and submits the approved payroll. Finance checks totals, approves the accrual and authorises the payout. HR cannot release bank payments.'],
            ['Other systems', 'Digital Marketing sends campaign budget requests and vendor bills through the Finance API; Finance controls approval, payment and accounting.'],
            ['Local build limits', 'No email, SMS, bank or mobile money call is made. “Sent” and “released” record what happened outside the system; nothing is paid by this app.'],
            ['Tax', 'Tax codes and rates are settings. Confirm every rate and due date with a qualified Tanzanian accountant before production use.'],
        ] as [$t, $d])
            <x-fin.card :title="$t"><p class="text-sm leading-6 text-gray-600">{{ $d }}</p></x-fin.card>
        @endforeach
    </div>
</x-fin.layout>
