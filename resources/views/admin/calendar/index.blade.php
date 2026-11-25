<x-layouts.admin title="Calendar" header="Calendar">
    @php
        $start = $month->copy()->startOfMonth()->startOfWeek(\Carbon\Carbon::MONDAY);
        $end = $month->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SUNDAY);
        $me = auth()->user();
    @endphp

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="mbui-card p-4 sm:p-5">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-gray-900">{{ $month->format('F Y') }}</h2>
                    <div class="flex items-center gap-1">
                        <a href="{{ route('admin.calendar.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50" aria-label="Previous month">&larr;</a>
                        <a href="{{ route('admin.calendar.index') }}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Today</a>
                        <a href="{{ route('admin.calendar.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="rounded-lg border border-gray-200 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50" aria-label="Next month">&rarr;</a>
                    </div>
                </div>

                <div class="grid grid-cols-7 border-l border-t border-gray-200 text-xs">
                    @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $d)
                        <div class="border-b border-r border-gray-200 bg-gray-50 px-2 py-1.5 text-center font-medium text-gray-500">{{ $d }}</div>
                    @endforeach
                    @for ($day = $start->copy(); $day->lte($end); $day->addDay())
                        @php
                            $key = $day->toDateString();
                            $inMonth = $day->month === $month->month;
                            $dayEvents = $byDay[$key] ?? collect();
                        @endphp
                        <a href="{{ route('admin.calendar.index', ['month' => $month->format('Y-m'), 'date' => $key]) }}#add"
                           style="min-height:4.5rem" class="border-b border-r border-gray-200 p-1.5 transition hover:bg-gray-50 {{ $inMonth ? 'bg-white' : 'bg-gray-50 text-gray-400' }}">
                            <span class="inline-flex h-6 w-6 items-center justify-center rounded-full text-xs {{ $day->isToday() ? 'bg-gray-900 font-semibold text-white' : '' }}">{{ $day->day }}</span>
                            @foreach ($dayEvents->take(2) as $e)
                                <span class="mt-0.5 block truncate rounded px-1 py-0.5 text-xs leading-tight {{ $e->visibility === 'admins' ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-900' }}" title="{{ $e->title }}">{{ $e->timeLabel() ? $e->timeLabel().' ' : '' }}{{ $e->title }}</span>
                            @endforeach
                            @if ($dayEvents->count() > 2)
                                <span class="mt-0.5 block text-xs text-gray-500">+{{ $dayEvents->count() - 2 }} more</span>
                            @endif
                        </a>
                    @endfor
                </div>
                <p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-amber-200"></span>Only me</span>
                    <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm bg-emerald-200"></span>All admins</span>
                    <span>Click a day to add an event on it.</span>
                </p>
            </div>

            <div class="mbui-card mt-6 p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900">Events in {{ $month->format('F Y') }}</h2>
                @forelse ($events as $e)
                    <details class="border-t border-gray-100 py-3 {{ $loop->first ? 'mt-3' : '' }}">
                        <summary class="flex cursor-pointer items-start justify-between gap-3" style="list-style:none">
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-gray-900">{{ $e->title }}</span>
                                <span class="block text-xs text-gray-500">
                                    {{ $e->event_date->format('D, d M Y') }}{{ $e->timeLabel() ? ' · '.$e->timeLabel() : '' }}
                                    · {{ \App\Models\CalendarEvent::VISIBILITY[$e->visibility] }}
                                    @if ((int) $e->created_by !== (int) $me->id) · by {{ $e->creator?->name ?? 'an admin' }} @endif
                                    @if ($e->remind) · reminder on the day @endif
                                </span>
                            </span>
                            @if ($e->editableBy($me))<span class="shrink-0 text-xs text-gray-500 underline">Edit</span>@endif
                        </summary>
                        @if ($e->notes)<p class="mt-2 whitespace-pre-line text-sm text-gray-600">{{ $e->notes }}</p>@endif
                        @if ($e->editableBy($me))
                            <form method="POST" action="{{ route('admin.calendar.update', $e) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
                                @csrf @method('PUT')
                                <div class="sm:col-span-2"><label class="mbui-label">Title</label><input name="title" value="{{ $e->title }}" maxlength="160" required class="mbui-input mt-1"></div>
                                <div><label class="mbui-label">Date</label><input type="date" name="event_date" value="{{ $e->event_date->toDateString() }}" required class="mbui-input mt-1"></div>
                                <div><label class="mbui-label">Time (optional)</label><input type="time" name="event_time" value="{{ $e->timeLabel() }}" class="mbui-input mt-1"></div>
                                <div class="sm:col-span-2"><label class="mbui-label">Notes</label><textarea name="notes" rows="2" maxlength="2000" class="mbui-input mt-1">{{ $e->notes }}</textarea></div>
                                <div>
                                    <label class="mbui-label">Who can see it</label>
                                    <select name="visibility" class="mbui-input mt-1">
                                        @foreach (\App\Models\CalendarEvent::VISIBILITY as $k => $label)<option value="{{ $k }}" @selected($e->visibility === $k)>{{ $label }}</option>@endforeach
                                    </select>
                                </div>
                                <label class="flex items-center gap-2 self-end pb-2 text-sm text-gray-700"><input type="checkbox" name="remind" value="1" @checked($e->remind) class="rounded border-gray-300"> Remind on the day</label>
                                <div class="flex gap-2 sm:col-span-2">
                                    <button class="rounded-lg bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700">Save</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('admin.calendar.destroy', $e) }}" class="mt-2" onsubmit="return confirm('Remove this event?')">
                                @csrf @method('DELETE')
                                <button class="text-sm text-red-700 hover:underline">Remove event</button>
                            </form>
                        @endif
                    </details>
                @empty
                    <p class="mt-3 text-sm text-gray-500">No events this month.</p>
                @endforelse
            </div>
        </div>

        <div class="space-y-6">
            <div id="add" class="mbui-card p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900">Add an event or reminder</h2>
                <form method="POST" action="{{ route('admin.calendar.store') }}" class="mt-3 space-y-3">
                    @csrf
                    <div><label class="mbui-label" for="cal-title">What is happening</label><input id="cal-title" name="title" value="{{ old('title') }}" maxlength="160" required class="mbui-input mt-1" placeholder="e.g. Pay hosting renewal">@error('title')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                    <div class="grid grid-cols-2 gap-3">
                        <div><label class="mbui-label" for="cal-date">Date</label><input id="cal-date" type="date" name="event_date" value="{{ old('event_date', $prefillDate) }}" required class="mbui-input mt-1">@error('event_date')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                        <div><label class="mbui-label" for="cal-time">Time (optional)</label><input id="cal-time" type="time" name="event_time" value="{{ old('event_time') }}" class="mbui-input mt-1"></div>
                    </div>
                    <div><label class="mbui-label" for="cal-notes">Notes</label><textarea id="cal-notes" name="notes" rows="2" maxlength="2000" class="mbui-input mt-1">{{ old('notes') }}</textarea></div>
                    <fieldset>
                        <legend class="mbui-label">Who can see it</legend>
                        <div class="mt-1 space-y-1.5 text-sm text-gray-700">
                            <label class="flex items-center gap-2"><input type="radio" name="visibility" value="private" @checked(old('visibility', 'private') === 'private') class="border-gray-300"> Only me</label>
                            <label class="flex items-center gap-2"><input type="radio" name="visibility" value="admins" @checked(old('visibility') === 'admins') class="border-gray-300"> All admins</label>
                        </div>
                    </fieldset>
                    <label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="remind" value="1" @checked(old('remind')) class="rounded border-gray-300"> Remind on the morning of that day</label>
                    <button class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">Add to calendar</button>
                </form>
            </div>

            <div class="mbui-card p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-gray-900">Coming up (next 30 days)</h2>
                @forelse ($upcoming as $e)
                    <div class="border-t border-gray-100 py-2.5 {{ $loop->first ? 'mt-2' : '' }}">
                        <p class="text-sm font-medium text-gray-900">{{ $e->title }}</p>
                        <p class="text-xs text-gray-500">{{ $e->event_date->isToday() ? 'Today' : $e->event_date->format('D, d M') }}{{ $e->timeLabel() ? ' · '.$e->timeLabel() : '' }} · {{ \App\Models\CalendarEvent::VISIBILITY[$e->visibility] }}</p>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-gray-500">Nothing coming up.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.admin>
