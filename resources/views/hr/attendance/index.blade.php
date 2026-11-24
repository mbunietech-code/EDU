<x-hr.layout title="Attendance" module="attendance">
    <x-hr.page-head no="08" title="Attendance & timesheets" subtitle="Check-ins, work hours and exceptions. Staff see their own; managers their team; HR everyone. Location is never recorded.">
        @if ($me)<x-hr.btn variant="secondary" icon="clock" type="button" x-data x-on:click="$dispatch('open-modal', 'correction')">Submit correction</x-hr.btn>@endif
        @if (hr_can('hr.attendance.manage'))
            <x-hr.btn variant="secondary" icon="download" :href="route('hr.attendance.export')">Export</x-hr.btn>
            <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'record')">Record attendance</x-hr.btn>
        @endif
    </x-hr.page-head>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-hr.kpi label="Checked in" :value="$stats['in']" :hint="hr_date($date)" />
        <x-hr.kpi label="Late arrivals" :value="$stats['late']" hint="Needs review" :tone="$stats['late'] ? 'warn' : 'default'" />
        <x-hr.kpi label="Missing" :value="max(0, $stats['missing'])" hint="No log yet" />
        <x-hr.kpi label="Open corrections" :value="$stats['corrections']" :href="route('hr.attendance.index', ['tab' => 'exceptions'])" />
    </div>
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['daily' => 'Daily logs', 'week' => 'Week grid', 'timesheets' => 'Timesheets', 'exceptions' => 'Exceptions & corrections']" /></div>
    @if ($tab === 'daily')
        <x-hr.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="date" name="date" value="{{ $date->toDateString() }}" class="rounded-lg border-gray-300 text-sm" aria-label="Date">
                <select name="department" class="rounded-lg border-gray-300 text-sm" aria-label="Department"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}" @selected((string) request('department') === (string) $id)>{{ $n }}</option>@endforeach</select>
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="">All statuses</option>@foreach (['present', 'late', 'absent', 'leave', 'missing'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
                <x-hr.btn variant="secondary" icon="filter">Filter</x-hr.btn>
            </form>
            @if ($rows->isEmpty())<x-hr.empty title="No people in this view" icon="clock" />@else
                <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Name</th><th>Department</th><th>Check in</th><th>Check out</th><th>Status</th><th>Source</th></tr></thead><tbody>
                    @foreach ($rows as $r)
                        <tr><td class="text-gray-500">{{ $r['p']->staff_number }}</td><td>{{ $r['p']->fullName() }}</td><td>{{ $r['p']->department?->name ?? '—' }}</td>
                            <td class="tabular-nums">{{ $r['a']?->check_in ? substr($r['a']->check_in, 0, 5) : '--' }}</td><td class="tabular-nums">{{ $r['a']?->check_out ? substr($r['a']->check_out, 0, 5) : '--' }}</td>
                            <td><x-hr.badge :status="['present' => 'approved', 'late' => 'pending', 'absent' => 'rejected', 'leave' => 'issued'][$r['a']?->status ?? ''] ?? 'overdue'" :label="ucfirst($r['a']?->status ?? 'missing')" /></td>
                            <td class="text-xs text-gray-500">{{ $r['a']?->source ?? '' }}</td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </x-hr.card>
    @elseif ($tab === 'week')
        <form method="GET" class="fin-filter"><input type="hidden" name="tab" value="week"><input type="date" name="week" value="{{ $weekStart->toDateString() }}" class="rounded-lg border-gray-300 text-sm" aria-label="Week"><x-hr.btn variant="secondary">Show week</x-hr.btn></form>
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th>@for ($i = 0; $i < 7; $i++)<th class="text-center">{{ $weekStart->copy()->addDays($i)->format('D d') }}</th>@endfor</tr></thead><tbody>
                @foreach ($people as $p)
                    @php $logs = ($week[$p->id] ?? collect())->keyBy(fn ($a) => $a->date->toDateString()); @endphp
                    <tr><td>{{ $p->fullName() }}</td>
                        @for ($i = 0; $i < 7; $i++)
                            @php $a = $logs[$weekStart->copy()->addDays($i)->toDateString()] ?? null; @endphp
                            <td class="text-center text-xs">@if ($a)<span class="rounded px-1.5 py-0.5 {{ ['present' => 'bg-emerald-50 text-emerald-700', 'late' => 'bg-amber-50 text-amber-800', 'leave' => 'bg-sky-50 text-sky-700', 'absent' => 'bg-red-50 text-red-700'][$a->status] ?? 'bg-gray-100' }}">{{ $a->check_in ? substr($a->check_in, 0, 5) : ucfirst($a->status) }}</span>@else<span class="text-gray-300">—</span>@endif</td>
                        @endfor
                    </tr>
                @endforeach
            </tbody></table></div>
        </x-hr.card>
    @elseif ($tab === 'timesheets')
        @if ($me && $myWeek)
            <x-hr.card title="My timesheet this week" :subtitle="$myWeek['hours'].' h worked · '.$myWeek['overtime'].' h approved overtime'" class="mb-6">
                <form method="POST" action="{{ route('hr.attendance.timesheet') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">@csrf
                    <x-hr.field label="Week starting" name="week" type="date" required :value="today()->startOfWeek()->toDateString()" />
                    <x-hr.field label="Notes" name="notes" class="flex-1" />
                    <x-hr.btn icon="send">Submit for approval</x-hr.btn></form>
            </x-hr.card>
        @endif
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Week</th><th>Person</th><th class="num">Hours</th><th class="num">Overtime</th><th>Notes</th><th>Status</th></tr></thead><tbody>
                @forelse ($timesheets as $t)<tr><td>{{ $t->week_start->format('d M Y') }}</td><td>{{ $t->staff?->fullName() }}</td><td class="num">{{ $t->hours + 0 }}</td><td class="num">{{ $t->overtime_hours + 0 }}</td><td class="max-w-xs truncate">{{ $t->notes }}</td><td><x-hr.badge :status="$t->status" /></td></tr>@empty<tr><td colspan="6" class="text-gray-500">No timesheets yet.</td></tr>@endforelse
            </tbody></table></div>
        </x-hr.card>
    @else
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Date</th><th>Person</th><th>Requested in / out</th><th>Reason</th><th>Status</th></tr></thead><tbody>
                @forelse ($corrections as $c)<tr><td>{{ $c->date->format('d M Y') }}</td><td>{{ $c->staff?->fullName() }}</td><td>{{ $c->check_in ? substr($c->check_in, 0, 5) : '--' }} / {{ $c->check_out ? substr($c->check_out, 0, 5) : '--' }}</td><td class="max-w-sm truncate">{{ $c->reason }}</td><td><x-hr.badge :status="$c->status" /></td></tr>@empty<tr><td colspan="5" class="text-gray-500">No corrections.</td></tr>@endforelse
            </tbody></table></div>
        </x-hr.card>
    @endif
    @if ($me)
        <x-hr.modal name="correction" title="Request attendance correction">
            <form method="POST" action="{{ route('hr.attendance.correction') }}" class="space-y-4">@csrf
                <x-hr.field label="Date" name="date" type="date" required :value="today()->toDateString()" />
                <div class="grid grid-cols-2 gap-3"><x-hr.field label="Check in" name="check_in" type="time" /><x-hr.field label="Check out" name="check_out" type="time" /></div>
                <x-hr.field label="Reason" name="reason" type="textarea" required />
                <div class="flex justify-end"><x-hr.btn>Send to manager</x-hr.btn></div></form>
        </x-hr.modal>
    @endif
    @if (hr_can('hr.attendance.manage'))
        <x-hr.modal name="record" title="Record attendance">
            <form method="POST" action="{{ route('hr.attendance.store') }}" class="space-y-4">@csrf
                <x-hr.field label="Person" name="staff_id" required :options="$people->mapWithKeys(fn ($p) => [$p->id => $p->fullName()])->all()" blank="Choose…" />
                <x-hr.field label="Date" name="date" type="date" required :value="today()->toDateString()" />
                <div class="grid grid-cols-2 gap-3"><x-hr.field label="Check in" name="check_in" type="time" /><x-hr.field label="Check out" name="check_out" type="time" /></div>
                <x-hr.field label="Status (blank = from times)" name="status" :options="['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'leave' => 'Leave', 'off' => 'Off']" blank="Automatic" />
                <x-hr.field label="Note" name="note" />
                <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
        </x-hr.modal>
    @endif
</x-hr.layout>
