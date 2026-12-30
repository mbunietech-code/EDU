<x-layouts.admin title="Messages" header="Messages">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Chats</h1>
            <p class="mt-1 text-sm text-gray-500">Conversations with customers. Open one to reply, or record a voice note.</p>
        </div>
        <div class="flex items-center gap-3">
            @if (\App\Services\AutoReplyService::available())
            @can('chat.manage')
                <a href="{{ route('admin.chat.auto-reply.edit') }}" class="inline-flex items-center justify-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50">Auto-reply</a>
            @endcan
            @endif
            <a href="{{ route('admin.chat.create') }}" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">New message</a>
        </div>
    </div>

    <div class="mt-6 mbui-card overflow-hidden">
        @php
            $tabs = [
                'all' => 'All',
                'unread' => 'Unread',
                'awaiting' => 'Awaiting reply',
                'replied' => 'Replied',
                'online' => 'Online now',
            ];
            $keep = array_filter(['search' => $search ?: null, 'period' => $period]);
        @endphp
        <div class="flex gap-1 overflow-x-auto border-b border-gray-200 px-2">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('admin.chat.index', $key === 'all' ? $keep : $keep + ['status' => $key]) }}"
                   class="inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-sm font-medium {{ $status === $key ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-800' }}">
                    {{ $label }}
                    <span class="rounded-full px-2 py-0.5 text-xs {{ $status === $key ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-600' }}">{{ $counts[$key] }}</span>
                </a>
            @endforeach
        </div>
        <div class="border-b border-gray-200 px-4 py-3">
            <form method="GET" class="flex flex-col gap-3 sm:flex-row">
                @if ($status !== 'all')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <input type="search" name="search" value="{{ $search }}" placeholder="Name, email or message text..." class="mbui-input sm:w-80">
                <select name="period" class="mbui-input sm:w-44">
                    <option value="">Any time</option>
                    <option value="today" @selected($period === 'today')>Active today</option>
                    <option value="7d" @selected($period === '7d')>Last 7 days</option>
                    <option value="30d" @selected($period === '30d')>Last 30 days</option>
                </select>
                <x-mbui.button type="submit" variant="secondary" class="!px-4 !py-2">Filter</x-mbui.button>
                @if ($search || $period || $status !== 'all')
                    <a href="{{ route('admin.chat.index') }}" class="mbui-anchor self-center text-sm">Clear</a>
                @endif
            </form>
        </div>
        @forelse ($conversations as $conversation)
            <a href="{{ route('admin.chat.show', $conversation) }}"
               class="flex items-center gap-3 border-b border-gray-100 p-4 transition hover:bg-gray-50">
                <span class="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-sm font-semibold text-white">
                    {{ strtoupper(substr($conversation->user->name, 0, 1)) }}
                    <span class="absolute bottom-0 right-0 h-3 w-3 rounded-full border-2 border-white {{ $conversation->user->isOnline() ? 'bg-gray-500' : 'bg-gray-300' }}"
                        title="{{ $conversation->user->isOnline() ? 'Online' : 'Offline' }}"></span>
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-3">
                        <p class="truncate text-sm font-semibold text-gray-900">{{ $conversation->user->name }}@if ($conversation->external_source === 'vpn') <span class="ml-1 rounded bg-indigo-50 px-1.5 py-0.5 text-xs font-medium text-indigo-700">VPN</span>@endif</p>
                        <span class="shrink-0 text-xs text-gray-400">
                            @if ($conversation->activeHandler())<span class="mr-2 rounded bg-gray-100 px-1.5 py-0.5 font-medium text-gray-700">Served by {{ $conversation->activeHandler()->name }}</span>@endif
                            {{ $conversation->latestMessage?->created_at->diffForHumans() ?? '-' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <p class="truncate text-sm {{ $conversation->unread > 0 ? 'font-medium text-gray-900' : 'text-gray-500' }}">
                            @php
                                $latestMessage = $conversation->latestMessage;
                                $messageType = $latestMessage?->type ?? 'text';
                            @endphp
                            @switch($messageType)
                                @case('text')
                                    {{ $latestMessage?->body ?? 'No message' }}
                                    @break
                                @case('image')
                                    Attached an image
                                    @break
                                @case('video')
                                    Attached a video
                                    @break
                                @case('audio')
                                    Attached a voice note
                                    @break
                                @default
                                    New message
                            @endswitch
                        </p>
                        @if ($conversation->unread > 0)
                            <span class="inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-indigo-600 px-1.5 text-xs font-semibold text-white">
                                {{ $conversation->unread > 99 ? '99+' : $conversation->unread }}
                            </span>
                        @endif
                    </div>
                </div>
            </a>
        @empty
            @if ($search || $period || $status !== 'all')
                <x-mbui.empty-state title="No conversations match" message="Try another tab, period or search." />
            @else
                <x-mbui.empty-state title="No conversations yet" message="When a customer sends a message it will appear here." />
            @endif
        @endforelse
    </div>

    <div class="mt-6">{{ $conversations->links() }}</div>

</x-layouts.admin>