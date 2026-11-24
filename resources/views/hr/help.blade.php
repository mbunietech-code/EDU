<x-hr.layout title="Help">
    <x-hr.page-head title="Help & support" subtitle="People → HR operations → approval → Finance → audit." />
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        @foreach ([
            ['Who sees what', 'HR Managers see all records and authorised salary data. HR Officers handle records without salaries. Line managers see their own team. Staff see only their own profile, attendance, leave and payslips.'],
            ['Approvals', 'Leave, overtime, attendance corrections and timesheets go to the line manager (or their delegate). Payroll drafts and salary changes go to an HR approver. Nobody approves their own request.'],
            ['Payroll and Finance', 'HR prepares and approves the payroll draft, then submits it to Finance. Finance verifies and pays. A submitted run is locked; if Finance returns it, HR revises a new version.'],
            ['Leave', 'Working days exclude weekends and public holidays. Overlapping requests and requests above the balance are refused. Reasons stay private.'],
            ['Confidential cases', 'Only case owners, investigators and HR administrators can open a case. Cases never appear in search, exports or notifications. Every view is logged.'],
            ['Local build limits', 'No email, SMS or e-signature is sent. "Offer sent", "signature requested" and announcements are recorded only. Statutory rates (PAYE, NSSF, SDL, WCF) are starting values to be confirmed.'],
            ['Report a problem', 'Send a message to an HR Manager from Messages, describing the page and what happened.'],
        ] as [$t, $d])
            <x-hr.card :title="$t"><p class="text-sm leading-6 text-gray-600">{{ $d }}</p></x-hr.card>
        @endforeach
    </div>
</x-hr.layout>
