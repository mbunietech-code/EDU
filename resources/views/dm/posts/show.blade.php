<x-dm.layout :title="$post->code" module="posts" :crumbs="[$post->code => null]">
    <x-dm.page-head :title="$post->title" :subtitle="$post->code.' · version '.$post->version.' · by '.($post->creator?->name ?? '—').($post->campaign ? ' · '.$post->campaign->name : '')">
        <x-dm.badge :status="$post->status" :label="config('digital.post_statuses.'.$post->status)" />
        @if (! in_array($post->status, ['published', 'archived']))<x-dm.btn variant="secondary" icon="pencil" :href="route('dm.posts.edit', $post)">Edit</x-dm.btn>@endif
        <form method="POST" action="{{ route('dm.posts.duplicate', $post) }}">@csrf<x-dm.btn variant="secondary">Duplicate</x-dm.btn></form>
        @if (in_array($post->status, ['draft', 'changes_requested']))<form method="POST" action="{{ route('dm.posts.submit', $post) }}">@csrf<x-dm.btn icon="check">Submit for review</x-dm.btn></form>@endif
    </x-dm.page-head>
    @if ($post->status === 'failed')<div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900"><strong>Not published.</strong> {{ $post->failure_reason }} (attempt {{ $post->attempts + 1 }})</div>@endif
    @if ($post->status === 'changes_requested' && ($last = $history->firstWhere('status', 'changes_requested')))<div class="mb-4 rounded-xl border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-900"><strong>Changes requested by {{ $last->decider?->name }}:</strong> {{ $last->comment }}</div>@endif
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-dm.card title="Channel preview">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @forelse ($channels as $c)
                        @php $limit = config('digital.caption_limits.'.$c->platform, 5000); $len = mb_strlen(trim($post->caption.' '.$post->hashtags)); @endphp
                        <div class="rounded-lg border border-gray-200 p-3">
                            <div class="flex items-center justify-between"><span class="text-xs font-semibold text-gray-500">{{ dm_platform($c->platform) }} · {{ $c->name }}</span><span class="text-[11px] {{ $len > $limit ? 'font-semibold text-red-700' : 'text-gray-400' }}">{{ $len }}/{{ $limit }}</span></div>
                            @if ($post->asset && str_starts_with((string) $post->asset->mime, 'image/') && $post->asset->mime !== 'image/svg+xml')<img src="{{ route('dm.assets.file', $post->asset) }}" alt="{{ $post->asset->title }}" class="mt-2 aspect-square w-full rounded object-cover">@elseif ($post->asset)<p class="mt-2 rounded bg-gray-50 px-2 py-6 text-center text-xs text-gray-500">{{ $post->asset->title }}</p>@endif
                            <p class="mt-2 whitespace-pre-line text-sm">{{ $c->platform === 'x' ? \Illuminate\Support\Str::limit($post->caption, 280) : $post->caption }}</p>
                            <p class="mt-1 text-sm text-indigo-700">{{ $post->hashtags }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">No channel chosen.</p>
                    @endforelse
                </div>
            </x-dm.card>
            <x-dm.card title="Status timeline" flush>
                @foreach ($timeline as $t)
                    <div class="flex gap-3 border-b border-gray-100 px-5 py-2.5 text-sm last:border-0"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-indigo-500"></span><span class="flex-1">{{ $t->summary }}<span class="block text-xs text-gray-500">{{ $t->user_name }} · {{ $t->created_at?->format('d M Y H:i') }}</span></span></div>
                @endforeach
                @foreach ($history->where('status', '!=', 'pending') as $h)
                    <div class="flex gap-3 border-b border-gray-100 px-5 py-2.5 text-sm last:border-0"><span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-amber-500"></span><span class="flex-1">Review: {{ str_replace('_', ' ', $h->status) }}{{ $h->self_approved ? ' (self-approved, logged)' : '' }}{{ $h->comment ? ' · '.$h->comment : '' }}<span class="block text-xs text-gray-500">{{ $h->decider?->name }} · {{ $h->decided_at?->format('d M Y H:i') }}</span></span></div>
                @endforeach
            </x-dm.card>
            <x-dm.card title="Versions" flush>
                @foreach ($post->versions->sortByDesc('version') as $v)
                    <details class="border-b border-gray-100 px-5 py-2.5 text-sm last:border-0"><summary class="cursor-pointer">v{{ $v->version }} · {{ $v->note }} · {{ $v->user?->name }} · {{ $v->created_at?->format('d M H:i') }}</summary><p class="mt-2 whitespace-pre-line text-xs text-gray-600">{{ $v->caption }}</p><p class="text-xs text-indigo-700">{{ $v->hashtags }}</p></details>
                @endforeach
            </x-dm.card>
        </div>
        <div class="space-y-6">
            <x-dm.card title="Publishing checklist">
                <ul class="space-y-2 text-sm">
                    @foreach ($checklist as $label => $ok)<li class="flex items-start gap-2"><x-dm.icon :name="$ok ? 'tick' : 'x'" class="mt-0.5 h-4 w-4 shrink-0 {{ $ok ? 'text-emerald-600' : 'text-gray-300' }}" /><span class="{{ $ok ? '' : 'text-gray-500' }}">{{ $label }}</span></li>@endforeach
                </ul>
                <p class="mt-3 text-xs text-gray-500">{{ $post->scheduled_at ? 'Time: '.$post->scheduled_at->format('D d M Y, H:i') : 'No time set' }}{{ $post->approver ? ' · approved by '.$post->approver->name.($post->self_approved ? ' (self)' : '') : '' }}</p>
            </x-dm.card>
            @if (dm_can('digital.publish') && in_array($post->status, ['approved', 'scheduled', 'failed']))
                <x-dm.card :title="$post->status === 'failed' ? 'Retry' : 'Schedule'">
                    <form method="POST" action="{{ route('dm.posts.schedule', $post) }}" class="space-y-3">@csrf
                        <x-dm.field label="Date and time (Africa/Dar_es_Salaam)" name="scheduled_at" type="datetime-local" required :value="($post->scheduled_at && $post->scheduled_at->isFuture() ? $post->scheduled_at : now()->addHour()->startOfHour())->format('Y-m-d\TH:i')" />
                        <x-dm.btn variant="secondary" class="w-full" icon="calendar">{{ $post->status === 'failed' ? 'Retry at this time' : 'Schedule' }}</x-dm.btn>
                    </form>
                </x-dm.card>
                <x-dm.card title="Publish">
                    <form method="POST" action="{{ route('dm.posts.publish', $post) }}" class="space-y-3">@csrf
                        <p class="text-xs text-gray-500">No platform API is connected. Post it on the platform yourself, then paste the live link.</p>
                        <x-dm.field label="Live post link" name="published_url" type="url" required placeholder="https://www.instagram.com/p/…" />
                        <x-dm.btn class="w-full" icon="send">Record as published</x-dm.btn>
                    </form>
                    @if ($post->status !== 'failed')
                        <form method="POST" action="{{ route('dm.posts.fail', $post) }}" class="mt-4 flex gap-2 border-t border-gray-100 pt-3">@csrf<input name="reason" required placeholder="Why it failed" class="flex-1 rounded-lg border-gray-300 text-xs" aria-label="Failure reason"><x-dm.btn size="sm" variant="secondary">Mark failed</x-dm.btn></form>
                    @endif
                </x-dm.card>
            @endif
            @if ($post->status === 'published')
                <x-dm.card title="Published">
                    <p class="text-sm">{{ $post->published_at?->format('d M Y H:i') }}</p>
                    @if ($post->published_url)<a href="{{ $post->published_url }}" target="_blank" rel="noopener noreferrer" class="fin-link break-all text-sm">{{ $post->published_url }}</a>@endif
                    <p class="mt-3 text-sm">Recorded results: {{ dm_num($post->metrics->sum('reach')) }} reach · {{ dm_num($post->metrics->sum('engagements')) }} engagements · {{ dm_num($post->metrics->sum('clicks')) }} clicks</p>
                    <a href="{{ route('dm.analytics', ['post' => $post->id]) }}" class="fin-link mt-2 inline-block text-sm">Enter results</a>
                </x-dm.card>
            @endif
            @if ($pending)<x-dm.card title="In review"><p class="text-sm text-gray-600">Sent {{ $pending->created_at->diffForHumans() }} by {{ $pending->requester?->name }}.</p>@if (dm_can('digital.content.approve'))<a href="{{ route('dm.approvals.index') }}" class="fin-link mt-2 inline-block text-sm">Open the approval queue</a>@endif</x-dm.card>@endif
            @if (dm_can('digital.publish') && ! in_array($post->status, ['published', 'archived']))
                <form method="POST" action="{{ route('dm.posts.archive', $post) }}" data-confirm="Archive this post?">@csrf<button class="text-sm text-gray-500 hover:text-red-600">Archive post</button></form>
            @endif
        </div>
    </div>
</x-dm.layout>
