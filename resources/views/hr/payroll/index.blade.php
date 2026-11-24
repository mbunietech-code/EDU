<x-hr.layout title="Payroll" module="payroll">
    <x-hr.page-head no="11" title="Payroll & compensation" subtitle="HR prepares; Finance validates and pays. Flow: HR draft → HR approval (not the preparer) → Finance verification → payment.">
        <form method="POST" action="{{ route('hr.payroll.draft') }}" class="flex items-center gap-2">@csrf
            <input type="month" name="month" value="{{ today()->format('Y-m') }}" class="rounded-lg border-gray-300 text-sm" aria-label="Month" required>
            <x-hr.btn icon="plus">Create draft</x-hr.btn>
        </form>
    </x-hr.page-head>
    @if ($current)
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
            <x-hr.kpi :label="$current->name" :value="ucfirst(str_replace('_', ' ', $current->status))" :hint="$current->staff_count.' people · v'.$current->hr_version" :href="route('hr.payroll.show', $current)" />
            <x-hr.kpi label="Gross pay" :value="$canSalary ? hr_money($current->gross_pay) : 'Restricted'" />
            <x-hr.kpi label="Deductions" :value="$canSalary ? hr_money($current->total_deductions) : 'Restricted'" />
            <x-hr.kpi label="Net pay" :value="$canSalary ? hr_money($current->net_pay) : 'Restricted'" />
        </div>
    @endif
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['drafts' => 'Payroll drafts', 'groups' => 'Pay groups', 'salaries' => 'Salary records', 'adjustments' => 'Adjustments']" /></div>
    @if ($tab === 'drafts')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Month</th><th>Run</th><th class="num">People</th><th>Status</th><th>Finance</th>@if ($canSalary)<th class="num">Net pay</th>@endif</tr></thead><tbody>
                @forelse ($periods as $p)
                    <tr><td>{{ $p->period_month->format('M Y') }}</td><td><a class="fin-link" href="{{ route('hr.payroll.show', $p) }}">{{ $p->name }}</a> <span class="text-xs text-gray-500">v{{ $p->hr_version }}</span></td><td class="num">{{ $p->items_count }}</td>
                        <td><x-hr.badge :status="['draft' => 'draft', 'hr_pending' => 'pending', 'hr_approved' => 'approved', 'submitted' => 'issued', 'returned' => 'returned', 'paid' => 'paid'][$p->status] ?? 'issued'" :label="str_replace('_', ' ', $p->status)" /></td>
                        <td class="max-w-xs truncate text-xs text-gray-500">{{ $p->finance_sync_message }}</td>@if ($canSalary)<td class="num">{{ hr_money($p->net_pay) }}</td>@endif</tr>
                @empty
                    <tr><td colspan="6" class="text-gray-500">No payroll yet. Create the first draft above.</td></tr>
                @endforelse
            </tbody></table></div>
        </x-hr.card>
    @elseif ($tab === 'groups')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Pay group</th><th>Worker types</th><th>Frequency</th><th>Basis</th><th>Statutory</th><th class="num">Members</th></tr></thead><tbody>
                @forelse ($groups as $g)<tr><td>{{ $g->name }}</td><td class="text-xs">{{ $g->worker_types ? collect($g->worker_types)->map(fn ($w) => config('hr.worker_types.'.$w))->join(', ') : 'Any' }}</td><td>{{ str_replace('_', ' ', $g->frequency) }}</td><td>{{ $g->pay_basis }}</td><td>{{ $g->statutory ? 'PAYE / NSSF / SDL / WCF' : 'None' }}</td><td class="num">{{ $g->members_count }}</td></tr>@empty<tr><td colspan="6" class="text-gray-500">No pay groups.</td></tr>@endforelse
            </tbody></table></div>
            <form method="POST" action="{{ route('hr.payroll.groups.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">@csrf
                <x-hr.field label="Name" name="name" required /><x-hr.field label="Frequency" name="frequency" :options="['monthly' => 'Monthly', 'weekly' => 'Weekly', 'per_session' => 'Per session']" />
                <x-hr.field label="Basis" name="pay_basis" :options="['salary' => 'Salary', 'hourly' => 'Hourly', 'stipend' => 'Stipend', 'fee' => 'Fee']" />
                <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="statutory" value="1" checked class="rounded border-gray-300 text-indigo-600"> Statutory deductions</label>
                <x-hr.btn variant="secondary" icon="plus" class="sm:col-span-4 sm:justify-self-end">Add pay group</x-hr.btn>
            </form>
        </x-hr.card>
    @elseif ($tab === 'salaries')
        @if (! $canSalary)
            <x-hr.card><x-hr.empty title="Salary records are restricted" icon="lock">Salary access must be granted explicitly (hr.salary.view).</x-hr.empty></x-hr.card>
        @else
            <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Department</th><th>Pay group</th><th class="num">Basic</th><th class="num">Allowances</th></tr></thead><tbody>
                @foreach ($salaries as $p)<tr><td><a class="fin-link" href="{{ route('hr.people.show', $p) }}">{{ $p->fullName() }}</a></td><td>{{ $p->department?->name }}</td><td>{{ $p->payGroup?->name ?? '—' }}</td><td class="num">{{ hr_money($p->basic_salary) }}</td><td class="num">{{ hr_money($p->allowances) }}</td></tr>@endforeach
            </tbody></table></div></x-hr.card>
        @endif
    @else
        <x-hr.card title="Salary change requests" subtitle="Maker-checker: a second HR approver applies each change." flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Effective</th>@if ($canSalary)<th class="num">Old</th><th class="num">New</th>@endif<th>Reason</th><th>By</th><th>Status</th></tr></thead><tbody>
                @forelse ($changes as $c)<tr><td>{{ $c->staff?->fullName() }}</td><td>{{ hr_date($c->effective_from) }}</td>@if ($canSalary)<td class="num">{{ hr_money($c->old_basic) }}</td><td class="num">{{ hr_money($c->new_basic) }}</td>@endif<td class="max-w-xs truncate">{{ $c->reason }}</td><td>{{ $c->requester?->name }}</td><td><x-hr.badge :status="$c->status" /></td></tr>@empty<tr><td colspan="7" class="text-gray-500">No changes.</td></tr>@endforelse
            </tbody></table></div>
        </x-hr.card>
    @endif
</x-hr.layout>
