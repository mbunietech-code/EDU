<x-hr.layout :title="$person->fullName()" module="people" :crumbs="[$person->fullName() => null]">
    <x-hr.page-head :title="$person->fullName()" :subtitle="$person->staff_number.' · '.$person->workerTypeLabel().' · '.($person->position?->name ?? 'No position').' · '.($person->department?->name ?? 'No department')">
        <x-hr.badge :status="$person->status === 'exited' ? 'closed' : 'active'" :label="\App\Hr\Models\Person::STATUSES[$person->status] ?? $person->status" />
        @if (hr_can('hr.people.manage'))
            <x-hr.btn variant="secondary" icon="pencil" :href="route('hr.people.edit', $person)">Edit</x-hr.btn>
            <x-hr.btn variant="secondary" type="button" x-data x-on:click="$dispatch('open-modal', 'status')">Change status</x-hr.btn>
            @if ($person->user)
                <form method="POST" action="{{ route('hr.people.unlink', $person) }}" onsubmit="return confirm('Unlink this HR record from {{ addslashes($person->user->name) }}? Both records stay.')">
                    @csrf
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Unlink team account</button>
                </form>
            @else
                <form method="POST" action="{{ route('hr.people.destroy', $person) }}" onsubmit="return confirm('Delete {{ addslashes($person->fullName()) }} from the HR directory? This keeps payroll and leave history out of view but does not delete any login account.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-red-700 ring-1 ring-inset ring-red-200 hover:bg-red-50">Delete person</button>
                </form>
            @endif
        @endif
        @if (hr_can('hr.payroll.prepare') && hr_can('hr.salary.view'))
            <x-hr.btn variant="secondary" icon="payroll" type="button" x-data x-on:click="$dispatch('open-modal', 'salary')">Salary change</x-hr.btn>
        @endif
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-hr.card title="Profile">
                <dl class="fin-dl lg:grid-cols-3">
                    <div><dt>Email</dt><dd>{{ $person->email ?? '—' }}</dd></div>
                    <div><dt>Phone</dt><dd>{{ $person->phone ?? '—' }}</dd></div>
                    <div><dt>Start date</dt><dd>{{ hr_date($person->hire_date) }}</dd></div>
                    <div><dt>Line manager</dt><dd>@if ($person->manager)<a class="fin-link" href="{{ route('hr.people.show', $person->manager) }}">{{ $person->manager->fullName() }}</a>@else — @endif</dd></div>
                    <div><dt>Team</dt><dd>{{ $person->team?->name ?? '—' }}</dd></div>
                    <div><dt>Location</dt><dd>{{ $person->work_location ?? '—' }}</dd></div>
                    <div><dt>Pay group</dt><dd>{{ $person->payGroup?->name ?? '—' }}</dd></div>
                    <div><dt>Bank / mobile</dt><dd>{{ $person->bank_name ?? '—' }} {{ $person->bank_account_number ? '••••'.substr($person->bank_account_number, -4) : '' }} {{ $person->mobile_money ? '· mobile ••••'.substr($person->mobile_money, -4) : '' }}</dd></div>
                    @if ($canSalary)
                        <div><dt>Basic salary</dt><dd class="font-semibold">{{ hr_money($person->basic_salary) }}</dd></div>
                        <div><dt>Allowances</dt><dd>{{ hr_money($person->allowances) }}</dd></div>
                    @endif
                    <div><dt>Emergency contact</dt><dd>{{ $person->emergency_contact ?? '—' }} {{ $person->emergency_contact_phone }}</dd></div>
                    @if ($person->reports->isNotEmpty())<div class="sm:col-span-2 lg:col-span-3"><dt>Direct reports</dt><dd>{{ $person->reports->map->fullName()->join(', ') }}</dd></div>@endif
                </dl>
            </x-hr.card>
            <x-hr.card title="Contracts" flush>
                @forelse ($person->contracts as $c)
                    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span>{{ $c->contract_number }} v{{ $c->version }} · {{ ucfirst(str_replace('_', ' ', $c->contract_type)) }} · {{ hr_date($c->start_date) }} – {{ hr_date($c->end_date) }}</span><span class="flex gap-2"><x-hr.badge :status="$c->status === 'active' ? 'active' : 'closed'" :label="$c->status" /><x-hr.badge :status="$c->signature_status === 'signed' ? 'approved' : 'pending'" :label="str_replace('_', ' ', $c->signature_status)" /></span></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No contracts.</p>
                @endforelse
            </x-hr.card>
            <x-hr.card title="Leave" flush>
                @forelse ($person->leaveRequests->take(8) as $l)
                    <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span>{{ $l->code }} · {{ $l->type?->name }} · {{ $l->starts_on->format('d M') }}–{{ $l->ends_on->format('d M Y') }} ({{ $l->days + 0 }}d)</span><x-hr.badge :status="$l->status" /></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No leave requests.</p>
                @endforelse
            </x-hr.card>
            @if ($salaryChanges->isNotEmpty() && $canSalary)
                <x-hr.card title="Salary history" flush>
                    @foreach ($salaryChanges as $s)
                        <div class="flex justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span>{{ hr_date($s->effective_from) }} · {{ hr_money($s->old_basic) }} → {{ hr_money($s->new_basic) }} · {{ $s->reason }}</span><x-hr.badge :status="$s->status" /></div>
                    @endforeach
                </x-hr.card>
            @endif
            <x-hr.card title="Change history" flush>
                @forelse ($history as $h)
                    <div class="border-b border-gray-100 px-5 py-2.5 text-xs last:border-0"><span class="text-gray-500">{{ $h->created_at?->format('d M Y H:i') }} · {{ $h->user_name }}</span> — {{ $h->summary }}</div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No history yet.</p>
                @endforelse
            </x-hr.card>
        </div>
        <div class="space-y-6">
            <x-hr.card title="Assets" flush>
                @forelse ($person->assignments->whereNull('returned_on') as $a)
                    <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0">{{ $a->asset?->tag }} · {{ $a->asset?->name }}<span class="block text-xs text-gray-500">since {{ hr_date($a->assigned_on) }}</span></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No assets assigned.</p>
                @endforelse
            </x-hr.card>
            <x-hr.card title="Training & certificates" flush>
                @foreach ($person->trainings as $t)<div class="flex justify-between border-b border-gray-100 px-5 py-2.5 text-sm"><span>{{ $t->program?->title }}</span><x-hr.badge :status="$t->status === 'completed' ? 'approved' : 'pending'" :label="$t->status" /></div>@endforeach
                @foreach ($person->certificates as $c)<div class="border-b border-gray-100 px-5 py-2.5 text-sm">{{ $c->name }}<span class="block text-xs {{ $c->expires_on && $c->expires_on->lt(today()->addDays(60)) ? 'text-red-600' : 'text-gray-500' }}">expires {{ hr_date($c->expires_on) }}</span></div>@endforeach
                @if ($person->trainings->isEmpty() && $person->certificates->isEmpty())<p class="px-5 py-4 text-sm text-gray-500">None.</p>@endif
            </x-hr.card>
            <x-hr.card title="Benefits" flush>
                @forelse ($person->benefits->where('status', 'active') as $b)<div class="border-b border-gray-100 px-5 py-2.5 text-sm">{{ $b->plan?->name }}</div>@empty<p class="px-5 py-4 text-sm text-gray-500">None.</p>@endforelse
            </x-hr.card>
            <x-hr.card title="Skills">
                <div class="flex flex-wrap gap-2">@forelse ($person->skills as $s)<span class="rounded-md bg-gray-100 px-2 py-1 text-xs">{{ $s->skill }} · {{ $s->level }}/5</span>@empty<span class="text-sm text-gray-500">None recorded.</span>@endforelse</div>
            </x-hr.card>
        </div>
    </div>
    <x-hr.modal name="status" title="Change status">
        <form method="POST" action="{{ route('hr.people.status', $person) }}" class="space-y-4">
            @csrf
            <x-hr.field label="New status" name="status" required :options="\App\Hr\Models\Person::STATUSES" :value="$person->status" />
            <x-hr.field label="Reason" name="reason" type="textarea" required />
            <p class="text-xs text-gray-500">For an exit, use Offboarding so clearances are tracked.</p>
            <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div>
        </form>
    </x-hr.modal>
    <x-hr.modal name="salary" title="Request salary change">
        <form method="POST" action="{{ route('hr.people.salary', $person) }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <x-hr.field label="New basic" name="new_basic" type="number" min="0" required :value="$canSalary ? $person->basic_salary : null" />
                <x-hr.field label="New allowances" name="new_allowances" type="number" min="0" :value="$canSalary ? $person->allowances : null" />
            </div>
            <x-hr.field label="Effective from" name="effective_from" type="date" required :value="today()->startOfMonth()->addMonth()->toDateString()" />
            <x-hr.field label="Reason" name="reason" type="textarea" required />
            <p class="text-xs text-gray-500">Another HR approver must approve it before it applies.</p>
            <div class="flex justify-end"><x-hr.btn>Send for approval</x-hr.btn></div>
        </form>
    </x-hr.modal>
</x-hr.layout>
