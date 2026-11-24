<x-dm.layout title="Content studio" module="studio">
    <x-dm.page-head no="04" title="Content studio" subtitle="Briefs, captions, hashtag sets and templates. Every save keeps a version.">
        <x-dm.btn variant="secondary" icon="upload" :href="route('dm.assets.index', ['new' => 1])">Upload media</x-dm.btn>
        <x-dm.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'content')">{{ ['brief' => 'Create brief', 'caption' => 'New caption', 'hashtags' => 'New hashtag set', 'template' => 'New template'][$kind] }}</x-dm.btn>
    </x-dm.page-head>
    <x-dm.tabs param="kind" :active="$kind" :tabs="['brief' => 'Briefs ('.($counts['brief'] ?? 0).')', 'caption' => 'Captions ('.($counts['caption'] ?? 0).')', 'hashtags' => 'Hashtags ('.($counts['hashtags'] ?? 0).')', 'template' => 'Brand templates ('.($counts['template'] ?? 0).')']" />
    <form method="GET" class="fin-filter mb-4"><input type="hidden" name="kind" value="{{ $kind }}"><input name="q" value="{{ request('q') }}" placeholder="Search title or text" class="rounded-lg border-gray-300 text-sm" aria-label="Search content"><x-dm.btn variant="secondary" size="sm">Search</x-dm.btn></form>
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-4">
        <div class="xl:col-span-3">
            @if ($items->isEmpty())
                <x-dm.card><x-dm.empty title="Nothing here yet" icon="pencil" /></x-dm.card>
            @else
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($items as $i)
                        <a href="{{ route('dm.studio.show', $i) }}" class="flex flex-col rounded-xl border border-gray-200 bg-white p-5 hover:border-indigo-300">
                            <span class="flex items-center justify-between gap-2"><span class="text-xs font-semibold text-gray-500">{{ $i->code }} · v{{ $i->version }}</span><x-dm.badge :status="$i->status" :label="str_replace('_', ' ', $i->status)" /></span>
                            <span class="mt-2 text-sm font-semibold">{{ $i->title }}</span>
                            <span class="mt-1 line-clamp-3 text-sm text-gray-600">{{ \Illuminate\Support\Str::limit($i->body, 160) }}</span>
                            <span class="mt-auto pt-3 text-xs text-gray-500">{{ $i->campaign?->name ?? 'No campaign' }}{{ $i->platform ? ' · '.dm_platform($i->platform) : '' }} · {{ $i->owner?->name }}</span>
                        </a>
                    @endforeach
                </div>
                @if ($items->hasPages())<div class="mt-4">{{ $items->links() }}</div>@endif
            @endif
        </div>
        <x-dm.card title="Recent media" subtitle="From Brand & Digital Assets" flush>
            @forelse ($assets as $a)
                <div class="flex items-center gap-3 border-b border-gray-100 px-5 py-2.5 last:border-0">
                    @if (str_starts_with((string) $a->mime, 'image/') && $a->mime !== 'image/svg+xml')<img src="{{ route('dm.assets.file', $a) }}" alt="" class="h-10 w-10 rounded object-cover">@else<span class="flex h-10 w-10 items-center justify-center rounded bg-gray-100"><x-dm.icon name="document" class="h-5 w-5 text-gray-400" /></span>@endif
                    <span class="min-w-0"><span class="block truncate text-sm">{{ $a->title }}</span><span class="block text-xs text-gray-500">{{ $a->code }} · {{ $a->usage_rights }}</span></span>
                </div>
            @empty
                <x-dm.empty title="No media yet" icon="cube" />
            @endforelse
        </x-dm.card>
    </div>
    <x-dm.modal name="content" title="New content" width="max-w-2xl" :show="request('new') == 1">
        <form method="POST" action="{{ route('dm.studio.store') }}" class="space-y-4">@csrf
            <div class="grid grid-cols-2 gap-3"><x-dm.field label="Type" name="kind" :options="['brief' => 'Brief', 'caption' => 'Caption', 'hashtags' => 'Hashtag set', 'template' => 'Brand template']" :value="$kind" />
                <x-dm.field label="Platform" name="platform" :options="config('digital.platforms')" blank="Any" /></div>
            <x-dm.field label="Title" name="title" required />
            <x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" />
            <x-dm.field label="Text" name="body" type="textarea" rows="8" placeholder="Brief: goal, audience, key message, call to action, deadline…" />
            <div class="flex justify-end"><x-dm.btn>Save draft</x-dm.btn></div></form>
    </x-dm.modal>
</x-dm.layout>
