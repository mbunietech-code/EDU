<x-hr.layout title="Onboarding" module="onboarding">
    <x-hr.page-head no="06" title="Onboarding & probation" subtitle="New joiners, role-based checklists and probation dates. Checklists differ for employees, interns, volunteers and freelancers.">
        <x-hr.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'template')">Template</x-hr.btn>
        <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'start')">Start onboarding</x-hr.btn>
    </x-hr.page-head>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-hr.kpi label="Active onboarding" :value="$stats['active']" :hint="$stats['dueWeek'].' task(s) due this week'" />
        <x-hr.kpi label="Completed" :value="$stats['completed']" hint="This month" />
        <x-hr.kpi label="Probation reviews" :value="$stats['probation']" hint="Due within 30 days" :tone="$stats['probation'] ? 'warn' : 'default'" />
        <x-hr.kpi label="Templates" :value="$templates->count()" hint="By worker type" />
    </div>
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['joiners' => 'New joiners', 'tasks' => 'Assigned tasks', 'probation' => 'Probation reviews', 'completed' => 'Completion', 'templates' => 'Onboarding templates']" /></div>
    @if ($tab === 'templates')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($templates as $t)
                <x-hr.card :title="$t->name" :subtitle="config('hr.worker_types.'.$t->worker_type)"><ol class="list-decimal space-y-1 pl-5 text-sm">@foreach ($t->tasks as $task)<li>{{ $task->title }} <span class="text-xs text-gray-500">· {{ $task->owner }} · day {{ $task->due_days }}</span></li>@endforeach</ol></x-hr.card>
            @empty
                <x-hr.card><x-hr.empty title="No templates" icon="tasks" /></x-hr.card>
            @endforelse
        </div>
    @elseif ($tab === 'tasks')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Task</th><th>New joiner</th><th>Owner</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
                @forelse ($tasks as $t)
                    <tr><td>{{ $t->title }}</td><td><a class="fin-link" href="{{ route('hr.onboarding.show', $t->onboarding_id) }}">{{ $t->onboarding->staff?->fullName() }}</a></td><td>{{ strtoupper($t->owner) }}</td>
                        <td class="{{ $t->due_on && $t->due_on->lt(today()) ? 'text-red-700' : '' }}">{{ hr_date($t->due_on) }}</td><td><x-hr.badge status="pending" :label="str_replace('_', ' ', $t->status)" /></td>
                        <td><form method="POST" action="{{ route('hr.onboarding.task', $t) }}">@csrf<input type="hidden" name="status" value="completed"><x-hr.btn size="sm" variant="secondary" icon="tick">Done</x-hr.btn></form></td></tr>
                @empty
                    <tr><td colspan="6" class="text-gray-500">No open tasks.</td></tr>
                @endforelse
            </tbody></table></div>
        </x-hr.card>
    @else
        <x-hr.card flush>
            @if ($list->isEmpty())
                <x-hr.empty title="Nothing here" icon="check" />
            @else
                <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Worker type</th><th>Start</th><th>Due</th><th>Progress</th><th>Probation ends</th><th>Status</th></tr></thead><tbody>
                    @foreach ($list as $o)
                        @php $done = $o->tasks->where('status', 'completed')->count(); $all = max(1, $o->tasks->count()); @endphp
                        <tr><td><a class="fin-link" href="{{ route('hr.onboarding.show', $o) }}">{{ $o->staff?->fullName() }}</a></td><td>{{ $o->staff?->workerTypeLabel() }}</td><td>{{ hr_date($o->start_date) }}</td><td>{{ hr_date($o->due_date) }}</td>
                            <td class="w-40"><div class="flex items-center gap-2"><div class="h-1.5 flex-1 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-indigo-500" style="width: {{ round($done / $all * 100) }}%"></div></div><span class="text-xs">{{ $done }}/{{ $o->tasks->count() }}</span></div></td>
                            <td>{{ hr_date($o->probation_end_date) }}</td><td><x-hr.badge :status="$o->status === 'completed' ? 'approved' : 'pending'" :label="$o->probation_outcome ?? str_replace('_', ' ', $o->status)" /></td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </x-hr.card>
    @endif
    <x-hr.modal name="start" title="Start onboarding">
        <form method="POST" action="{{ route('hr.onboarding.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Person" name="staff_id" required :options="$peopleOptions" blank="Choose…" />
            <x-hr.field label="Template" name="template_id" :options="$templates->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.$t->worker_type.')'])->all()" blank="Default for their worker type" />
            <div class="flex justify-end"><x-hr.btn>Start</x-hr.btn></div></form>
    </x-hr.modal>
    <x-hr.modal name="template" title="Onboarding template">
        <form method="POST" action="{{ route('hr.onboarding.templates.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Name" name="name" required /><x-hr.field label="Worker type" name="worker_type" required :options="config('hr.worker_types')" />
            <x-hr.field label="Tasks (one per line, optional “| owner”: hr, manager, it, new_joiner)" name="tasks" type="textarea" required placeholder="Signed agreement | hr&#10;Laptop and email | it&#10;Meet the team | manager" />
            <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
    </x-hr.modal>
</x-hr.layout>
