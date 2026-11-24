<x-hr.layout title="HR Calendar" module="calendar">
    <x-hr.page-head no="02" title="HR Calendar" subtitle="Events, holidays, interviews, leave and contract alerts. Leave reasons are never shown here.">
        <x-hr.btn variant="secondary" icon="download" :href="route('hr.calendar.ics')">Subscribe / export (.ics)</x-hr.btn>
        @if (hr_can('hr.people.manage') || hr_can('hr.leave.manage'))
            <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'event')">Event</x-hr.btn>
        @endif
    </x-hr.page-head>
    @php
        $colors = ['leave' => 'bg-sky-50 text-sky-800', 'interview' => 'bg-indigo-50 text-indigo-800', 'contract' => 'bg-red-50 text-red-800', 'holiday' => 'bg-emerald-50 text-emerald-800',
            'probation' => 'bg-amber-50 text-amber-800', 'birthday' => 'bg-gray-100 text-gray-700', 'review' => 'bg-amber-50 text-amber-800'];
    @endphp
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <x-hr.btn variant="secondary" size="sm" icon="chevron-right" class="rotate-180" :href="route('hr.calendar', ['month' => $month->copy()->subMonth()->format('Y-m'), 'type' => $type])" aria-label="Previous month"></x-hr.btn>
        <h2 class="w-40 text-center text-base font-semibold">{{ $month->format('F Y') }}</h2>
        <x-hr.btn variant="secondary" size="sm" icon="chevron-right" :href="route('hr.calendar', ['month' => $month->copy()->addMonth()->format('Y-m'), 'type' => $type])" aria-label="Next month"></x-hr.btn>
        <span class="mx-2 h-5 w-px bg-gray-200"></span>
        @foreach (['' => 'All events', 'leave' => 'Leave', 'interview' => 'Interviews', 'contract' => 'Contracts', 'holiday' => 'Holidays', 'birthday' => 'Birthdays'] as $k => $v)
            <a href="{{ route('hr.calendar', ['month' => $month->format('Y-m'), 'type' => $k ?: null]) }}" class="rounded-full px-3 py-1 text-xs font-medium {{ (string) $type === (string) $k ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50' }}">{{ $v }}</a>
        @endforeach
    </div>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-4">
        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white xl:col-span-3">
            <div class="grid min-w-[42rem] grid-cols-7 border-b border-gray-200 bg-gray-50 text-center text-xs font-semibold uppercase text-gray-500">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)<div class="py-2">{{ $d }}</div>@endforeach
            </div>
            <div class="grid min-w-[42rem] grid-cols-7">
                @for ($d = $from->copy(); $d->lte($to); $d->addDay())
                    @php $items = $byDay[$d->toDateString()] ?? collect(); @endphp
                    <div class="min-h-[6.5rem] border-b border-r border-gray-100 p-1.5 {{ $d->month !== $month->month ? 'bg-gray-50/60' : '' }}">
                        <p class="mb-1 text-xs font-semibold {{ $d->isToday() ? 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-indigo-600 text-white' : ($d->month !== $month->month ? 'text-gray-300' : 'text-gray-600') }}">{{ $d->day }}</p>
                        @foreach ($items->take(3) as $i)
                            <p class="mb-0.5 truncate rounded px-1.5 py-0.5 text-[11px] font-medium {{ $colors[$i['type']] ?? 'bg-gray-100 text-gray-700' }}" title="{{ $i['title'] }}">{{ $i['time'] ? $i['time'].' ' : '' }}{{ $i['title'] }}</p>
                        @endforeach
                        @if ($items->count() > 3)<p class="text-[11px] text-gray-500">+{{ $items->count() - 3 }} more</p>@endif
                    </div>
                @endfor
            </div>
        </div>
        <x-hr.card title="Upcoming" flush>
            @forelse ($upcoming as $i)
                <div class="flex gap-3 border-b border-gray-100 px-5 py-3 last:border-0"><span class="w-12 shrink-0 text-xs font-semibold uppercase text-indigo-600">{{ $i['date']->format('d M') }}</span><span class="text-sm">{{ $i['title'] }}</span></div>
            @empty
                <x-hr.empty title="Nothing upcoming" icon="calendar" />
            @endforelse
        </x-hr.card>
    </div>
    <x-hr.modal name="event" title="Add calendar item" :show="request()->boolean('new')">
        <form method="POST" action="{{ route('hr.calendar.store') }}" class="space-y-4">
            @csrf
            <x-hr.field label="Title" name="title" required />
            <div class="grid grid-cols-2 gap-3">
                <x-hr.field label="Type" name="type" required :options="['event' => 'Event', 'meeting' => 'Meeting', 'review' => 'Review', 'training' => 'Training', 'holiday' => 'Public holiday']" />
                <x-hr.field label="Visibility" name="visibility" required :options="['public' => 'Everyone', 'hr' => 'HR team only', 'private' => 'Private']" />
                <x-hr.field label="Date" name="starts_on" type="date" required :value="today()->toDateString()" />
                <x-hr.field label="Time (optional)" name="time_label" placeholder="10:00" />
            </div>
            <x-hr.field label="Description" name="description" type="textarea" />
            <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div>
        </form>
    </x-hr.modal>
</x-hr.layout>
