<x-dm.layout title="Posts" module="posts">
    <x-dm.page-head no="05" title="Post management" subtitle="Draft → review → approved → scheduled → published. Officers submit; only the DMO approves, schedules and publishes.">
        <x-dm.btn icon="plus" :href="route('dm.posts.create')">Create post</x-dm.btn>
    </x-dm.page-head>
    @php $tabs = ['all' => 'All'] + collect(config('digital.post_statuses'))->mapWithKeys(fn ($l, $k) => [$k => $l.' ('.($counts[$k] ?? 0).')'])->all(); @endphp
    <x-dm.tabs :active="$tab" :tabs="$tabs" />
    <form method="GET" class="fin-filter mb-4"><input type="hidden" name="tab" value="{{ $tab }}">
        <input name="q" value="{{ request('q') }}" placeholder="Title, caption or reference" class="rounded-lg border-gray-300 text-sm" aria-label="Search posts">
        <select name="campaign" class="rounded-lg border-gray-300 text-sm" aria-label="Campaign"><option value="">All campaigns</option>@foreach ($campaigns as $id => $n)<option value="{{ $id }}" @selected(request('campaign') == $id)>{{ $n }}</option>@endforeach</select>
        <x-dm.btn variant="secondary" size="sm">Filter</x-dm.btn>
    </form>
    <x-dm.card flush>
        @if ($posts->isEmpty())
            <x-dm.empty title="No posts here" icon="send"><a href="{{ route('dm.posts.create') }}" class="fin-link">Create the first one</a></x-dm.empty>
        @else
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Post</th><th>Channels</th><th>Campaign</th><th>When</th><th>Status</th><th>By</th></tr></thead><tbody>
                @foreach ($posts as $p)
                    <tr>
                        <td><a class="fin-link" href="{{ route('dm.posts.show', $p) }}">{{ $p->title }}</a><p class="text-xs text-gray-500">{{ $p->code }} · v{{ $p->version }}{{ $p->self_approved ? ' · self-approved' : '' }}</p></td>
                        <td><div class="flex flex-wrap gap-1">@foreach ($p->channel_ids ?? [] as $id)@if (isset($channels[$id]))<span class="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-700">{{ dm_platform($channels[$id]->platform) }}</span>@endif @endforeach</div></td>
                        <td>{{ $p->campaign?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap">{{ $p->published_at ? $p->published_at->format('d M H:i') : ($p->scheduled_at ? $p->scheduled_at->format('d M H:i') : '—') }}</td>
                        <td><x-dm.badge :status="$p->status" :label="config('digital.post_statuses.'.$p->status)" />@if ($p->status === 'failed')<p class="mt-0.5 max-w-48 truncate text-xs text-red-700" title="{{ $p->failure_reason }}">{{ $p->failure_reason }}</p>@endif</td>
                        <td>{{ $p->creator?->name }}</td>
                    </tr>
                @endforeach
            </tbody></table></div>
            @if ($posts->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $posts->links() }}</div>@endif
        @endif
    </x-dm.card>
</x-dm.layout>
