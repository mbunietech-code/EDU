<x-dm.layout title="Notifications" module="notifications">
    <x-dm.page-head no="15" title="Notifications & activity" subtitle="Alerts, scheduled-post failures and the activity history. Shown in this app only.">
        <form method="POST" action="{{ route('dm.notifications.read') }}">@csrf<x-dm.btn variant="secondary" icon="tick">Mark all read</x-dm.btn></form>
    </x-dm.page-head>
    <x-dm.tabs :active="$tab" :tabs="['alerts' => 'Alerts', 'failures' => 'Scheduled failures', 'activity' => 'Activity history', 'preferences' => 'Preferences']" />
    @if ($tab === 'preferences')
        <x-dm.card title="What should notify me" subtitle="Critical failures are always shown so nothing is silently lost.">
            <form method="POST" action="{{ route('dm.notifications.prefs') }}" class="space-y-2">@csrf
                @foreach (\App\Digital\Services\NotificationService::TYPES as $k => $l)
                    <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="types[]" value="{{ $k }}" @checked($prefs[$k] ?? true) class="rounded border-gray-300 text-indigo-600">{{ $l }}</label>
                @endforeach
                <div class="pt-2"><x-dm.btn>Save preferences</x-dm.btn></div>
            </form>
        </x-dm.card>
    @elseif ($tab === 'activity')
        <x-dm.card flush>
            @forelse ($activity as $l)
                <div class="flex gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-gray-400"></span><span class="flex-1">{{ $l->summary }}<span class="block text-xs text-gray-500">{{ $l->user_name }} · <code>{{ $l->event }}</code> · {{ $l->created_at?->format('d M Y H:i') }}</span></span></div>
            @empty
                <x-dm.empty title="No activity" icon="clock" />
            @endforelse
            @if ($activity && $activity->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $activity->links() }}</div>@endif
        </x-dm.card>
    @else
        <x-dm.card flush>
            @forelse ($items as $n)
                <a href="{{ route('dm.notifications.open', $n->id) }}" class="flex gap-3 border-b border-gray-100 px-5 py-3 last:border-0 {{ $n->read_at ? 'hover:bg-gray-50' : 'bg-indigo-50/40 hover:bg-indigo-50' }}">
                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $n->severity === 'critical' ? 'bg-red-600' : ($n->severity === 'warning' ? 'bg-amber-500' : 'bg-indigo-500') }}"></span>
                    <span class="min-w-0 flex-1"><span class="block text-sm {{ $n->read_at ? '' : 'font-semibold' }}">{{ $n->title }}</span>@if ($n->body)<span class="block text-xs text-gray-600">{{ $n->body }}</span>@endif
                        <span class="block text-xs text-gray-500">{{ \App\Digital\Services\NotificationService::TYPES[$n->type] ?? $n->type }} · {{ $n->created_at->diffForHumans() }}</span></span>
                    @if ($n->severity === 'critical')<x-dm.badge status="failed" label="Critical" />@endif
                </a>
            @empty
                <x-dm.empty :title="$tab === 'failures' ? 'No publishing failures' : 'You are all caught up'" icon="bell" />
            @endforelse
            @if ($items->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $items->links() }}</div>@endif
        </x-dm.card>
    @endif
</x-dm.layout>
