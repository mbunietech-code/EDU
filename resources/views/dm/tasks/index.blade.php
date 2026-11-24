<x-dm.layout title="Tasks" module="tasks">
    <x-dm.page-head no="11" title="Team & task management" subtitle="One DMO today; officers join as the team grows. Drag cards between columns.">
        <x-dm.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'task')">Create task</x-dm.btn>
    </x-dm.page-head>
    @php $cols = ['todo' => 'To do', 'doing' => 'In progress', 'review' => 'Review', 'done' => 'Done']; @endphp
    <div class="mb-4 flex flex-wrap items-center gap-2">
        @if (dm_can('digital.team'))<div class="inline-flex rounded-lg border border-gray-300 bg-white p-0.5 text-sm">@foreach (['team' => 'Team tasks', 'mine' => 'My tasks'] as $k => $l)<a href="{{ request()->fullUrlWithQuery(['scope' => $k]) }}" class="rounded-md px-3 py-1 {{ $scope === $k ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $l }}</a>@endforeach</div>@endif
        <form method="GET" class="ml-auto"><input type="hidden" name="scope" value="{{ $scope }}"><select name="campaign" onchange="this.form.submit()" class="rounded-lg border-gray-300 py-1.5 text-sm" aria-label="Campaign"><option value="">All campaigns</option>@foreach ($campaigns as $id => $n)<option value="{{ $id }}" @selected(request('campaign') == $id)>{{ $n }}</option>@endforeach</select></form>
    </div>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-4">
        <div class="fin-scroll xl:col-span-3" x-data="{ drag: null, async move(status) { if (!this.drag) return; const f = new FormData(); f.append('_token', document.querySelector('meta[name=csrf-token]').content); f.append('status', status);
                const r = await fetch(this.drag, { method: 'POST', body: f, headers: { 'Accept': 'application/json' } }); if (r.ok) { location.reload() } else { const j = await r.json().catch(() => ({})); alert(j.message || 'Could not move the task.') } this.drag = null } }">
            <div class="grid min-w-[760px] grid-cols-4 gap-3">
                @foreach ($cols as $k => $l)
                    @php $col = $tasks->where('status', $k); @endphp
                    <div class="rounded-xl bg-gray-100 p-2" @dragover.prevent @drop.prevent="move('{{ $k }}')">
                        <p class="flex items-center justify-between px-1 pb-2 text-xs font-semibold uppercase tracking-wider text-gray-600">{{ $l }} <span class="rounded-full bg-white px-2 text-[11px]">{{ $col->count() }}</span></p>
                        <div class="space-y-2">
                            @foreach ($col as $t)
                                @php $done = collect($t->checklist)->where('done', true)->count(); $all = count($t->checklist ?? []); @endphp
                                <a href="{{ request()->fullUrlWithQuery(['open' => $t->id]) }}" draggable="true" @dragstart="drag = '{{ route('dm.tasks.status', $t) }}'" class="block cursor-move rounded-lg border bg-white p-2.5 {{ $open && $open->id === $t->id ? 'border-indigo-400' : 'border-gray-200 hover:border-indigo-300' }}">
                                    <span class="block text-sm font-medium">{{ $t->title }}</span>
                                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-gray-500">
                                        @if ($t->priority === 'high')<x-dm.badge status="high" label="High" />@endif
                                        <span>{{ $t->assignee?->name ?? 'Unassigned' }}</span>
                                        @if ($t->due_on)<span class="{{ $t->due_on->lt(today()) && $t->status !== 'done' ? 'font-semibold text-red-700' : '' }}">· {{ $t->due_on->format('d M') }}</span>@endif
                                        @if ($all)<span>· {{ $done }}/{{ $all }}</span>@endif
                                        @if ($t->comments_count)<span>· {{ $t->comments_count }} comments</span>@endif
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="space-y-6">
            @if ($open)
                <x-dm.card :title="$open->title" :subtitle="$open->code.' · '.($open->assignee?->name ?? 'Unassigned')">
                    @if ($open->description)<p class="whitespace-pre-line text-sm text-gray-700">{{ $open->description }}</p>@endif
                    <p class="mt-2 text-xs text-gray-500">Due {{ dm_date($open->due_on) }}{{ $open->campaign ? ' · '.$open->campaign->name : '' }}</p>
                    @if ($open->checklist)
                        <ul class="mt-3 space-y-1">
                            @foreach ($open->checklist as $i => $item)
                                <li><form method="POST" action="{{ route('dm.tasks.check', $open) }}">@csrf<input type="hidden" name="item" value="{{ $i }}"><button class="flex items-center gap-2 text-left text-sm"><span class="flex h-4 w-4 items-center justify-center rounded border {{ $item['done'] ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-gray-300' }}">@if ($item['done'])<x-dm.icon name="tick" class="h-3 w-3" />@endif</span><span class="{{ $item['done'] ? 'text-gray-400 line-through' : '' }}">{{ $item['text'] }}</span></button></form></li>
                            @endforeach
                        </ul>
                    @endif
                    <form method="POST" action="{{ route('dm.tasks.status', $open) }}" class="mt-4 flex gap-2">@csrf<select name="status" class="flex-1 rounded-lg border-gray-300 text-sm" aria-label="Status">@foreach ($cols as $k => $l)<option value="{{ $k }}" @selected($open->status === $k)>{{ $l }}</option>@endforeach</select><x-dm.btn size="sm" variant="secondary">Update</x-dm.btn></form>
                    <div class="mt-4 space-y-2 border-t border-gray-100 pt-3">
                        @foreach ($open->comments as $cm)<div class="text-sm"><p class="text-xs text-gray-500">{{ $cm->user?->name }} · {{ $cm->created_at?->format('d M H:i') }}</p><p>{{ $cm->body }}</p></div>@endforeach
                        <form method="POST" action="{{ route('dm.tasks.comment', $open) }}" class="flex gap-2">@csrf<input name="body" required placeholder="Comment" class="flex-1 rounded-lg border-gray-300 text-sm" aria-label="Comment"><x-dm.btn size="sm">Add</x-dm.btn></form>
                    </div>
                </x-dm.card>
            @endif
            <x-dm.card title="Workload" subtitle="Open tasks per person" flush>
                @forelse ($team as $id => $n)
                    @php $w = $workload[$id] ?? 0; @endphp
                    <div class="flex items-center gap-3 border-b border-gray-100 px-5 py-2.5 text-sm last:border-0"><span class="w-32 truncate">{{ $n }}</span><div class="h-1.5 flex-1 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $w > 6 ? 'bg-red-500' : 'bg-indigo-500' }}" style="width: {{ min(100, $w * 12) }}%"></div></div><span class="w-6 text-right font-medium">{{ $w }}</span></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No team members yet.</p>
                @endforelse
            </x-dm.card>
        </div>
    </div>
    <x-dm.modal name="task" title="Create task" :show="request('new') == 1">
        <form method="POST" action="{{ route('dm.tasks.store') }}" class="space-y-4">@csrf
            <x-dm.field label="Title" name="title" required />
            <x-dm.field label="Details" name="description" type="textarea" />
            <div class="grid grid-cols-2 gap-3">
                @if (dm_can('digital.team'))<x-dm.field label="Assign to" name="assignee_id" :options="$team" blank="Me" />@endif
                <x-dm.field label="Priority" name="priority" :options="['normal' => 'Normal', 'high' => 'High', 'low' => 'Low']" />
                <x-dm.field label="Due" name="due_on" type="date" /><x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" />
            </div>
            <x-dm.field label="Checklist (one item per line)" name="checklist" type="textarea" rows="4" />
            <div class="flex justify-end"><x-dm.btn>Create</x-dm.btn></div></form>
    </x-dm.modal>
</x-dm.layout>
