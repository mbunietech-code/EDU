<x-hr.layout title="Leave" module="leave">
    <x-hr.page-head no="10" title="Leave & holidays" subtitle="Requests, balances and the absence calendar. Working days exclude weekends and public holidays; balances follow the worker type.">
        @if (hr_can('hr.leave.manage'))<x-hr.btn variant="secondary" icon="download" :href="route('hr.leave.export')">Export</x-hr.btn>@endif
        @if ($me)<x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'request')">Request leave</x-hr.btn>@endif
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-hr.kpi label="Pending approvals" :value="$stats['pending']" hint="Manager queue" :tone="$stats['pending'] ? 'warn' : 'default'" :href="route('hr.leave.index', ['status' => 'pending'])" />
        <x-hr.kpi label="Approved this month" :value="$stats['approvedMonth']" hint="Across teams" />
        <x-hr.kpi label="Upcoming leave" :value="$stats['upcoming']" hint="Next 30 days" />
    </div>
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="array_filter(['requests' => 'Leave requests', 'balances' => 'Balances', 'calendar' => 'Leave calendar', 'types' => hr_can('hr.leave.manage') ? 'Leave types' : null, 'holidays' => 'Public holidays'])" /></div>
    @if ($tab === 'requests')
        <x-hr.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4"><select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="">All</option>@foreach (['pending', 'approved', 'rejected', 'cancelled'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select><x-hr.btn variant="secondary" icon="filter">Filter</x-hr.btn></form>
            @if ($requests->isEmpty())<x-hr.empty title="No leave requests" icon="sun" />@else
                <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Request</th><th>Person</th><th>Type</th><th>Dates</th><th class="num">Days</th><th>Status</th><th></th></tr></thead><tbody>
                    @foreach ($requests as $l)
                        <tr><td class="text-gray-500">{{ $l->code }}</td><td>{{ $l->staff?->fullName() }}</td><td>{{ $l->type?->name }}</td><td>{{ $l->starts_on->format('d M') }} – {{ $l->ends_on->format('d M Y') }}</td><td class="num">{{ $l->days + 0 }}</td><td><x-hr.badge :status="$l->status" /></td>
                            <td>@if ($l->status === 'pending' && ((int) $me?->id === (int) $l->staff_id || hr_can('hr.leave.manage')))<form method="POST" action="{{ route('hr.leave.cancel', $l) }}" data-confirm="Cancel this request?">@csrf<button class="text-xs text-gray-500 hover:text-red-600">Cancel</button></form>@endif</td></tr>
                    @endforeach
                </tbody></table></div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $requests->links() }}</div>
            @endif
        </x-hr.card>
    @elseif ($tab === 'balances')
        <x-hr.card :title="'Balances '.$year" flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Type</th><th class="num">Entitled</th><th class="num">Adjusted</th><th class="num">Taken</th><th class="num">Available</th>@if (hr_can('hr.leave.manage'))<th></th>@endif</tr></thead><tbody>
                @foreach ($balances as $b)
                    @foreach ($b['rows'] as $bal)
                        <tr><td>{{ $loop->first ? $b['p']->fullName() : '' }}</td><td>{{ $bal->type?->name }}</td><td class="num">{{ $bal->entitled + 0 }}</td><td class="num">{{ $bal->adjusted + 0 }}</td><td class="num">{{ $bal->taken + 0 }}</td>
                            <td class="num font-semibold">{{ app(\App\Hr\Services\LeaveService::class)->available($bal) }}</td>
                            @if (hr_can('hr.leave.manage'))
                                <td x-data><button type="button" class="fin-link text-xs" x-on:click="$dispatch('open-modal', 'adj-{{ $bal->id }}')">Adjust</button>
                                    <x-hr.modal name="adj-{{ $bal->id }}" title="Adjust {{ $bal->type?->name }} · {{ $b['p']->fullName() }}">
                                        <form method="POST" action="{{ route('hr.leave.adjust', $bal) }}" class="space-y-4">@csrf<x-hr.field label="Days (+ / -)" name="days" type="number" step="0.5" required /><x-hr.field label="Reason" name="reason" required /><div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
                                    </x-hr.modal></td>
                            @endif
                        </tr>
                    @endforeach
                @endforeach
            </tbody></table></div>
        </x-hr.card>
    @elseif ($tab === 'calendar')
        <x-hr.card title="Upcoming absence (next 30 days)" subtitle="Reasons are private and not shown." flush>
            @forelse ($upcoming as $l)<div class="flex justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span>{{ $l->staff?->fullName() }}</span><span class="text-gray-600">{{ $l->starts_on->format('d M') }} – {{ $l->ends_on->format('d M') }} · {{ $l->days + 0 }} day(s)</span></div>@empty<x-hr.empty title="Nobody is on leave in the next 30 days" icon="sun" />@endforelse
        </x-hr.card>
    @elseif ($tab === 'types')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Code</th><th>Type</th><th class="num">Days / year</th><th>Paid</th><th>Eligible worker types</th><th>Status</th></tr></thead><tbody>
                @foreach ($types as $t)<tr><td class="font-medium">{{ $t->code }}</td><td>{{ $t->name }}</td><td class="num">{{ $t->days_per_year + 0 }}</td><td>{{ $t->paid ? 'Yes' : 'No' }}</td><td class="text-xs">{{ $t->worker_types ? collect($t->worker_types)->map(fn ($w) => config('hr.worker_types.'.$w))->join(', ') : 'All' }}</td><td><x-hr.badge :status="$t->is_active ? 'active' : 'inactive'" /></td></tr>@endforeach
            </tbody></table></div>
            <form method="POST" action="{{ route('hr.leave.types.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">@csrf
                <x-hr.field label="Code" name="code" required /><x-hr.field label="Name" name="name" required /><x-hr.field label="Days per year" name="days_per_year" type="number" step="0.5" min="0" required />
                <div><span class="mb-1 block text-sm font-medium text-gray-700">Eligible</span><div class="flex flex-wrap gap-2">@foreach (config('hr.worker_types') as $k => $v)<label class="flex items-center gap-1 text-xs"><input type="checkbox" name="worker_types[]" value="{{ $k }}" class="rounded border-gray-300 text-indigo-600">{{ $v }}</label>@endforeach</div></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="paid" value="1" checked class="rounded border-gray-300 text-indigo-600"> Paid</label>
                <x-hr.btn variant="secondary" icon="plus">Add leave type</x-hr.btn>
            </form>
            <p class="border-t border-gray-100 px-5 py-3 text-xs text-gray-500">Entitlements must follow employment law and contracts (e.g. Tanzania ELRA). Confirm with counsel before go-live.</p>
        </x-hr.card>
    @else
        <x-hr.card :title="'Public holidays '.$year" flush>
            @forelse ($holidays as $h)<div class="flex justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span>{{ $h->name }}</span><span>{{ $h->date->format('D d M') }}</span></div>@empty<x-hr.empty title="No holidays entered" icon="calendar" />@endforelse
            @if (hr_can('hr.leave.manage'))
                <form method="POST" action="{{ route('hr.leave.holidays.store') }}" class="flex flex-col gap-3 border-t border-gray-100 p-5 sm:flex-row sm:items-end">@csrf<x-hr.field label="Date" name="date" type="date" required /><x-hr.field label="Holiday" name="name" required class="flex-1" /><x-hr.btn variant="secondary" icon="plus">Add</x-hr.btn></form>
            @endif
        </x-hr.card>
    @endif
    @if ($me)
        <x-hr.modal name="request" title="Request leave" :show="request()->boolean('new') || $errors->has('leave_type_id')">
            @if (! $myTypes)
                <p class="text-sm text-gray-600">No leave types are available for your worker type.</p>
            @else
                <form method="POST" action="{{ route('hr.leave.store') }}" class="space-y-4">@csrf
                    <x-hr.field label="Leave type" name="leave_type_id" required :options="$myTypes" />
                    <div class="grid grid-cols-2 gap-3"><x-hr.field label="From" name="starts_on" type="date" required :value="today()->addDay()->toDateString()" /><x-hr.field label="To" name="ends_on" type="date" required :value="today()->addDay()->toDateString()" /></div>
                    <x-hr.field label="Reason (private)" name="reason" type="textarea" />
                    <p class="text-xs text-gray-500">Goes to your line manager. Overlapping dates and requests above your balance are refused.</p>
                    <div class="flex justify-end"><x-hr.btn>Submit</x-hr.btn></div></form>
            @endif
        </x-hr.modal>
    @endif
</x-hr.layout>
