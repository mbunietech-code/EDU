<x-hr.layout title="Organization" module="org">
    <x-hr.page-head no="04" title="Organization structure" subtitle="Departments, teams, positions and reporting lines. Circular reporting is blocked.">
        @if (hr_can('hr.org.manage'))
            <x-hr.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'team')">Team</x-hr.btn>
            <x-hr.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'position')">Position</x-hr.btn>
            <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'dept')">Department</x-hr.btn>
        @endif
    </x-hr.page-head>
    <x-hr.tabs :active="$tab" :tabs="['chart' => 'Org chart', 'departments' => 'Departments', 'teams' => 'Teams & units', 'positions' => 'Positions', 'lines' => 'Reporting lines']" />
    @if ($tab === 'chart')
        @php
            $render = function ($person, $depth) use (&$render, $people) {
                $kids = $people->where('manager_staff_id', $person->id);
                $out = '<li class="mt-2"><a href="'.route('hr.people.show', $person).'" class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm hover:border-indigo-300"><span class="font-medium text-gray-900">'.e($person->fullName()).'</span><span class="text-xs text-gray-500">'.e($person->position?->name ?? $person->workerTypeLabel()).'</span></a>';
                if ($kids->isNotEmpty() && $depth < 8) {
                    $out .= '<ul class="ml-6 border-l border-gray-200 pl-4">';
                    foreach ($kids as $k) { $out .= $render($k, $depth + 1); }
                    $out .= '</ul>';
                }
                return $out.'</li>';
            };
        @endphp
        <x-hr.card title="Reporting hierarchy" subtitle="From people with no manager down">
            @if ($roots->isEmpty())<x-hr.empty title="No people yet" icon="users" />@else<ul>{!! $roots->map(fn ($r) => $render($r, 0))->join('') !!}</ul>@endif
        </x-hr.card>
    @elseif ($tab === 'departments')
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($departments as $d)
                <x-hr.card :title="$d->name" :subtitle="($d->code ? $d->code.' · ' : '').($d->parent ? 'under '.$d->parent->name : 'Top level')">
                    <p class="text-2xl font-bold">{{ $d->people_count }}</p><p class="text-xs text-gray-500">active people · head: {{ $d->head?->fullName() ?? 'not set' }}</p>
                    @if (hr_can('hr.org.manage'))
                        <form method="POST" action="{{ route('hr.org.departments.update', $d) }}" class="mt-3 flex gap-2">
                            @csrf @method('PUT')<input type="hidden" name="name" value="{{ $d->name }}">
                            <select name="head_staff_id" class="flex-1 rounded-lg border-gray-300 text-xs" aria-label="Department head"><option value="">Head…</option>@foreach ($peopleOptions as $id => $n)<option value="{{ $id }}" @selected($d->head_staff_id === $id)>{{ $n }}</option>@endforeach</select>
                            <x-hr.btn size="sm" variant="secondary">Assign</x-hr.btn>
                        </form>
                    @endif
                </x-hr.card>
            @empty
                <x-hr.card><x-hr.empty title="No departments" icon="building" /></x-hr.card>
            @endforelse
        </div>
    @elseif ($tab === 'teams')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Team</th><th>Department</th><th>Lead</th><th class="num">Members</th></tr></thead><tbody>
                @forelse ($teams as $t)<tr><td>{{ $t->name }}</td><td>{{ $t->department?->name ?? '—' }}</td><td>{{ $t->lead?->fullName() ?? '—' }}</td><td class="num">{{ $t->members_count }}</td></tr>@empty<tr><td colspan="4" class="text-gray-500">No teams yet.</td></tr>@endforelse
            </tbody></table></div>
        </x-hr.card>
    @elseif ($tab === 'positions')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Position</th><th>Department</th><th>Grade</th><th>Reports to</th></tr></thead><tbody>
                @forelse ($positions as $p)<tr><td>{{ $p->name }}</td><td>{{ $p->department?->name ?? '—' }}</td><td>{{ $p->salary_grade ?? '—' }}</td><td>{{ $p->reportsTo?->name ?? '—' }}</td></tr>@empty<tr><td colspan="4" class="text-gray-500">No positions yet.</td></tr>@endforelse
            </tbody></table></div>
        </x-hr.card>
    @else
        <x-hr.card title="Assign line manager" subtitle="Approvals for leave, overtime and timesheets route to this manager.">
            @if (hr_can('hr.org.manage'))
                <form method="POST" action="{{ route('hr.org.manager') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:items-end">
                    @csrf
                    <x-hr.field label="Person" name="staff_id" required :options="$peopleOptions" blank="Choose…" />
                    <x-hr.field label="Reports to" name="manager_staff_id" :options="$peopleOptions" blank="No manager" />
                    <x-hr.btn>Save</x-hr.btn>
                </form>
            @endif
            <div class="fin-scroll mt-5"><table class="fin-table"><thead><tr><th>Person</th><th>Reports to</th></tr></thead><tbody>
                @foreach ($people->sortBy('first_name') as $p)<tr><td>{{ $p->fullName() }}</td><td>{{ $people->firstWhere('id', $p->manager_staff_id)?->fullName() ?? '—' }}</td></tr>@endforeach
            </tbody></table></div>
        </x-hr.card>
    @endif
    @if (hr_can('hr.org.manage'))
        <x-hr.modal name="dept" title="Add department">
            <form method="POST" action="{{ route('hr.org.departments.store') }}" class="space-y-4">@csrf
                <x-hr.field label="Name" name="name" required /><x-hr.field label="Code" name="code" />
                <x-hr.field label="Head" name="head_staff_id" :options="$peopleOptions" blank="—" />
                <x-hr.field label="Parent department" name="parent_id" :options="$departments->pluck('name', 'id')->all()" blank="Top level" />
                <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
        </x-hr.modal>
        <x-hr.modal name="team" title="Add team">
            <form method="POST" action="{{ route('hr.org.teams.store') }}" class="space-y-4">@csrf
                <x-hr.field label="Name" name="name" required /><x-hr.field label="Department" name="finance_department_id" :options="$departments->pluck('name', 'id')->all()" blank="—" />
                <x-hr.field label="Lead" name="lead_staff_id" :options="$peopleOptions" blank="—" />
                <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
        </x-hr.modal>
        <x-hr.modal name="position" title="Add position">
            <form method="POST" action="{{ route('hr.org.positions.store') }}" class="space-y-4">@csrf
                <x-hr.field label="Name" name="name" required /><x-hr.field label="Department" name="finance_department_id" :options="$departments->pluck('name', 'id')->all()" blank="—" />
                <x-hr.field label="Salary grade" name="salary_grade" /><x-hr.field label="Reports to position" name="reports_to_position_id" :options="$positions->pluck('name', 'id')->all()" blank="—" />
                <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
        </x-hr.modal>
    @endif
</x-hr.layout>
