<x-dm.layout title="Content calendar" module="calendar">
    <x-dm.page-head no="03" title="Content calendar" subtitle="All times Africa/Dar_es_Salaam. Drag an approved post to another day to reschedule (DMO).">
        <x-dm.btn variant="secondary" icon="download" :href="route('dm.calendar.ics')">Export (.ics)</x-dm.btn>
        @if (dm_can('digital.publish'))<x-dm.btn variant="secondary" icon="calendar" type="button" x-data x-on:click="$dispatch('open-modal', 'event')">Holiday / milestone</x-dm.btn>@endif
        <x-dm.btn icon="plus" :href="route('dm.posts.create')">New post</x-dm.btn>
    </x-dm.page-head>
    @php
        $prev = $view === 'week' ? $anchor->copy()->subWeek() : $anchor->copy()->subMonthNoOverflow();
        $next = $view === 'week' ? $anchor->copy()->addWeek() : $anchor->copy()->addMonthNoOverflow();
        $byDay = $posts->groupBy(fn ($p) => $p->scheduled_at->toDateString());
        $evByDay = $events->groupBy(fn ($e) => $e->date->toDateString());
        $chip = ['draft' => 'bg-gray-100 text-gray-700', 'in_review' => 'bg-indigo-50 text-indigo-700', 'changes_requested' => 'bg-orange-50 text-orange-700', 'approved' => 'bg-emerald-50 text-emerald-700',
            'scheduled' => 'bg-amber-50 text-amber-800', 'published' => 'bg-emerald-600 text-white', 'failed' => 'bg-red-50 text-red-700'];
    @endphp
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ request()->fullUrlWithQuery(['date' => $prev->toDateString()]) }}" class="rounded-lg border border-gray-300 bg-white p-2 hover:bg-gray-50" aria-label="Previous"><x-dm.icon name="chevron-right" class="h-4 w-4 rotate-180" /></a>
        <span class="min-w-40 text-center text-base font-semibold">{{ $view === 'week' ? $start->format('d M').' – '.$end->format('d M Y') : $anchor->format('F Y') }}</span>
        <a href="{{ request()->fullUrlWithQuery(['date' => $next->toDateString()]) }}" class="rounded-lg border border-gray-300 bg-white p-2 hover:bg-gray-50" aria-label="Next"><x-dm.icon name="chevron-right" class="h-4 w-4" /></a>
        <a href="{{ request()->fullUrlWithQuery(['date' => today()->toDateString()]) }}" class="fin-link ml-1 text-sm">Today</a>
        <div class="flex w-full flex-wrap gap-2 sm:ml-auto sm:w-auto">
            <div class="inline-flex rounded-lg border border-gray-300 bg-white p-0.5 text-sm">
                @foreach (['month' => 'Month', 'week' => 'Week'] as $k => $l)<a href="{{ request()->fullUrlWithQuery(['view' => $k]) }}" class="rounded-md px-3 py-1 {{ $view === $k ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $l }}</a>@endforeach
            </div>
            <form method="GET" class="flex w-full flex-wrap gap-2 sm:w-auto"><input type="hidden" name="view" value="{{ $view }}"><input type="hidden" name="date" value="{{ $anchor->toDateString() }}">
                <select name="channel" onchange="this.form.submit()" class="min-w-0 flex-1 rounded-lg border-gray-300 py-1.5 text-sm sm:flex-none" aria-label="Channel"><option value="">All channels</option>@foreach ($channelOptions as $id => $n)<option value="{{ $id }}" @selected(request('channel') == $id)>{{ $n }}</option>@endforeach</select>
                <select name="status" onchange="this.form.submit()" class="min-w-0 flex-1 rounded-lg border-gray-300 py-1.5 text-sm sm:flex-none" aria-label="Status"><option value="">All statuses</option>@foreach (config('digital.post_statuses') as $k => $l)@continue($k === 'archived')<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
            </form>
        </div>
    </div>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-4">
        <div class="xl:col-span-3">
            <div class="fin-scroll rounded-xl border border-gray-200 bg-white"
                 x-data="{ drag: null, async drop(day) { if (!this.drag) return; const f = new FormData(); f.append('_token', document.querySelector('meta[name=csrf-token]').content); f.append('scheduled_at', day + ' ' + this.drag.time);
                    const r = await fetch(this.drag.url, { method: 'POST', body: f, headers: { 'Accept': 'application/json' } }); if (r.ok) { location.reload() } else { const j = await r.json().catch(() => ({})); alert(j.message || 'Could not reschedule.') } this.drag = null } }">
                <div class="grid min-w-[760px] grid-cols-7 border-b border-gray-200 bg-gray-50 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<div class="py-2">{{ $d }}</div>@endforeach
                </div>
                <div class="grid min-w-[760px] grid-cols-7">
                    @for ($d = $start->copy(); $d->lte($end); $d->addDay())
                        @php $key = $d->toDateString(); $out = $view === 'month' && $d->month !== $anchor->month; @endphp
                        <div class="{{ $view === 'week' ? 'min-h-72' : 'min-h-28' }} border-b border-r border-gray-100 p-1.5 {{ $out ? 'bg-gray-50/60' : '' }} {{ $d->isToday() ? 'ring-2 ring-inset ring-indigo-200' : '' }}"
                             @dragover.prevent @drop.prevent="drop('{{ $key }}')">
                            <div class="flex items-center justify-between"><span class="text-xs font-semibold {{ $out ? 'text-gray-300' : 'text-gray-600' }}">{{ $d->day }}</span>
                                @if (! $d->isPast() || $d->isToday())<a href="{{ route('dm.posts.create', ['date' => $key]) }}" class="text-gray-300 hover:text-indigo-600" aria-label="New post on {{ $key }}"><x-dm.icon name="plus" class="h-3.5 w-3.5" /></a>@endif</div>
                            @foreach ($evByDay[$key] ?? [] as $e)<p class="mt-1 truncate rounded bg-gray-900 px-1.5 py-0.5 text-[11px] text-white" title="{{ $e->title }}">{{ $e->title }}</p>@endforeach
                            @foreach ($byDay[$key] ?? [] as $p)
                                @php $movable = dm_can('digital.publish') && in_array($p->status, ['approved', 'scheduled', 'failed'], true); @endphp
                                <a href="{{ route('dm.posts.show', $p) }}" class="mt-1 block truncate rounded px-1.5 py-0.5 text-[11px] font-medium {{ $chip[$p->status] ?? 'bg-gray-100' }} {{ $movable ? 'cursor-move' : '' }}"
                                   @if ($movable) draggable="true" @dragstart="drag = { url: '{{ route('dm.posts.schedule', $p) }}', time: '{{ $p->scheduled_at->format('H:i') }}' }" @endif
                                   title="{{ $p->title }} · {{ config('digital.post_statuses.'.$p->status) }}">{{ $p->scheduled_at->format('H:i') }} {{ collect($p->channel_ids)->map(fn ($id) => strtoupper(mb_substr($channels[$id]->platform ?? '?', 0, 2)))->join('·') }} {{ $p->title }}</a>
                            @endforeach
                        </div>
                    @endfor
                </div>
            </div>
            <div class="mt-3 flex flex-wrap gap-3 text-xs text-gray-600">@foreach ($chip as $s => $cls)<span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded {{ $cls }}"></span>{{ config('digital.post_statuses.'.$s) }}</span>@endforeach<span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded bg-gray-900"></span>Holiday / milestone</span></div>
        </div>
        <x-dm.card title="Scheduled queue" subtitle="Approved and scheduled posts" flush>
            @forelse ($queue as $p)
                <a href="{{ route('dm.posts.show', $p) }}" class="block border-b border-gray-100 px-5 py-3 text-sm last:border-0 hover:bg-gray-50">
                    <span class="flex items-center justify-between gap-2"><span class="truncate font-medium">{{ $p->title }}</span><x-dm.badge :status="$p->status" :label="config('digital.post_statuses.'.$p->status)" /></span>
                    <span class="block text-xs text-gray-500">{{ $p->scheduled_at ? $p->scheduled_at->format('D d M · H:i') : 'No time set' }}</span>
                </a>
            @empty
                <x-dm.empty title="Queue is empty" icon="calendar" />
            @endforelse
        </x-dm.card>
    </div>
    @if (dm_can('digital.publish'))
        <x-dm.modal name="event" title="Add holiday or milestone">
            <form method="POST" action="{{ route('dm.calendar.events') }}" class="space-y-4">@csrf
                <x-dm.field label="Title" name="title" required placeholder="Independence Day / Course launch" />
                <div class="grid grid-cols-2 gap-3"><x-dm.field label="Type" name="kind" :options="['holiday' => 'Holiday', 'milestone' => 'Milestone', 'launch' => 'Launch']" /><x-dm.field label="Date" name="date" type="date" required /></div>
                <x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" />
                <div class="flex justify-end"><x-dm.btn>Add</x-dm.btn></div></form>
        </x-dm.modal>
    @endif
</x-dm.layout>
