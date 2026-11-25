<x-hr.layout title="Shifts" module="shifts">
    <x-hr.page-head no="09" title="Shifts & overtime" subtitle="Weekly roster and overtime control. Clashes and leave are flagged; only approved overtime flows to payroll.">
        @if ($me)<x-hr.btn variant="secondary" icon="clock" type="button" x-data x-on:click="$dispatch('open-modal', 'ot')">Request overtime</x-hr.btn>@endif
        @if (hr_can('hr.shifts.manage'))<x-hr.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'tpl')">Shift template</x-hr.btn>@endif
    </x-hr.page-head>
    <x-hr.tabs :active="$tab" :tabs="['planner' => 'Shift planner', 'templates' => 'Shift templates', 'overtime' => 'Overtime requests']" />
    @if ($tab === 'planner')
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <x-hr.btn variant="secondary" size="sm" :href="route('hr.shifts.index', ['week' => $weekStart->copy()->subWeek()->toDateString()])">Previous</x-hr.btn>
            <p class="px-2 text-sm font-semibold">Week {{ $weekStart->format('d M') }} – {{ $weekStart->copy()->addDays(6)->format('d M Y') }}</p>
            <x-hr.btn variant="secondary" size="sm" :href="route('hr.shifts.index', ['week' => $weekStart->copy()->addWeek()->toDateString()])">Next</x-hr.btn>
            @if ($canPlan)
                <form method="POST" action="{{ route('hr.shifts.copy') }}" class="ml-auto" data-confirm="Copy this week's shifts into next week?">@csrf<input type="hidden" name="from" value="{{ $weekStart->toDateString() }}"><input type="hidden" name="to" value="{{ $weekStart->copy()->addWeek()->toDateString() }}"><x-hr.btn variant="secondary" size="sm" icon="refresh">Copy week to next week</x-hr.btn></form>
            @endif
        </div>
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th>@for ($i = 0; $i < 7; $i++)<th class="text-center">{{ $weekStart->copy()->addDays($i)->format('D d') }}</th>@endfor</tr></thead><tbody>
                @forelse ($people as $p)
                    <tr><td>{{ $p->fullName() }}</td>
                        @for ($i = 0; $i < 7; $i++)
                            @php $d = $weekStart->copy()->addDays($i); $s = $shifts[$p->id][$d->toDateString()] ?? null; $onLeave = $leave->first(fn ($l) => $l->staff_id === $p->id && $d->between($l->starts_on, $l->ends_on)); @endphp
                            <td class="text-center">
                                @if ($canPlan)
                                    <form method="POST" action="{{ route('hr.shifts.assign') }}">@csrf<input type="hidden" name="staff_id" value="{{ $p->id }}"><input type="hidden" name="date" value="{{ $d->toDateString() }}">
                                        <select name="shift_template_id" onchange="if(this.value==='OFF'||this.value==='PROJ'){this.name='label'};this.form.submit()" class="w-20 rounded border-gray-300 py-0.5 text-xs {{ $onLeave ? 'bg-gray-100' : '' }}" aria-label="Shift for {{ $p->first_name }} {{ $d->format('D') }}">
                                            <option value="">{{ $s?->label ?? ($onLeave ? 'LEAVE' : '—') }}</option>
                                            @foreach ($templates as $t)<option value="{{ $t->id }}">{{ $t->code }}</option>@endforeach
                                            <option value="OFF">OFF</option><option value="PROJ">PROJ</option>
                                        </select></form>
                                @else
                                    <span class="text-xs">{{ $s?->label ?? ($onLeave ? 'LEAVE' : '—') }}</span>
                                @endif
                            </td>
                        @endfor
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-gray-500">No people in your scope.</td></tr>
                @endforelse
            </tbody></table></div>
        </x-hr.card>
        <p class="mt-2 text-xs text-gray-500">Codes: @foreach ($templates as $t){{ $t->code }} = {{ substr($t->starts_at, 0, 5) }}–{{ substr($t->ends_at, 0, 5) }}; @endforeach OFF = day off; PROJ = project / field day; blue = approved leave.</p>
    @elseif ($tab === 'templates')
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Code</th><th>Name</th><th>Start</th><th>End</th></tr></thead><tbody>
            @forelse ($templates as $t)<tr><td class="font-medium">{{ $t->code }}</td><td>{{ $t->name }}</td><td>{{ substr($t->starts_at, 0, 5) }}</td><td>{{ substr($t->ends_at, 0, 5) }}</td></tr>@empty<tr><td colspan="4" class="text-gray-500">No templates.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @else
        @php $pending = $overtime->where('status', 'pending'); @endphp
        <p class="mb-3 text-sm text-gray-600">{{ $pending->count() }} pending request(s) · {{ $pending->sum('hours') + 0 }} requested hours · approved overtime is paid in the next payroll draft.</p>
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Date</th><th>Person</th><th class="num">Hours</th><th>Reason</th><th>Status</th><th>Payroll</th></tr></thead><tbody>
            @forelse ($overtime as $o)<tr><td>{{ $o->date->format('d M Y') }}</td><td>{{ $o->staff?->fullName() }}</td><td class="num">{{ $o->hours + 0 }}</td><td class="max-w-xs truncate">{{ $o->reason }}</td><td><x-hr.badge :status="$o->status" /></td><td class="text-xs">{{ $o->payroll_period_id ? 'Included' : '—' }}</td></tr>@empty<tr><td colspan="6" class="text-gray-500">No overtime requests.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @endif
    <x-hr.modal name="ot" title="Request overtime">
        <form method="POST" action="{{ route('hr.shifts.overtime') }}" class="space-y-4">@csrf
            @if ($canPlan)<x-hr.field label="For (blank = myself)" name="staff_id" :options="$people->mapWithKeys(fn ($p) => [$p->id => $p->fullName()])->all()" blank="Myself" />@endif
            <div class="grid grid-cols-2 gap-3"><x-hr.field label="Date" name="date" type="date" required :value="today()->toDateString()" /><x-hr.field label="Hours" name="hours" type="number" step="0.5" min="0.5" max="12" required /></div>
            <x-hr.field label="Reason" name="reason" type="textarea" required />
            <div class="flex justify-end"><x-hr.btn>Send for approval</x-hr.btn></div></form>
    </x-hr.modal>
    <x-hr.modal name="tpl" title="Shift template">
        <form method="POST" action="{{ route('hr.shifts.templates.store') }}" class="grid grid-cols-2 gap-3">@csrf
            <x-hr.field label="Name" name="name" required /><x-hr.field label="Code" name="code" required placeholder="08-17" />
            <x-hr.field label="Starts" name="starts_at" type="time" required /><x-hr.field label="Ends" name="ends_at" type="time" required />
            <div class="col-span-2 flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
    </x-hr.modal>
</x-hr.layout>
