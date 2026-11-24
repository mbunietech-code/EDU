<x-dm.layout :title="$item->code" module="studio" :crumbs="[$item->code => null]">
    <x-dm.page-head :title="$item->title" :subtitle="$item->code.' · '.ucfirst($item->kind).' · version '.$item->version.' · '.($item->owner?->name ?? '—')">
        <x-dm.badge :status="$item->status" :label="str_replace('_', ' ', $item->status)" />
        @if ($item->kind === 'caption' && in_array($item->status, ['approved', 'draft']))<x-dm.btn variant="secondary" icon="send" :href="route('dm.posts.create', ['content' => $item->id])">Use in a post</x-dm.btn>@endif
        @if ($item->status === 'draft')<form method="POST" action="{{ route('dm.studio.submit', $item) }}">@csrf<x-dm.btn icon="check">Submit for review</x-dm.btn></form>@endif
    </x-dm.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3" x-data="{ text: {{ json_encode($item->body ?? '') }} }">
        <x-dm.card title="Editor" class="lg:col-span-2">
            <form method="POST" action="{{ route('dm.studio.update', $item) }}" class="space-y-4">@csrf @method('PUT')
                <input type="hidden" name="kind" value="{{ $item->kind }}">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Title" name="title" required :value="$item->title" class="sm:col-span-2" /><x-dm.field label="Platform" name="platform" :options="config('digital.platforms')" blank="Any" :value="$item->platform" /></div>
                <x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" :value="$item->campaign_id" />
                <div><label for="body" class="mb-1 block text-sm font-medium text-gray-700">Text</label>
                    <textarea id="body" name="body" rows="10" x-model="text" class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500">{{ old('body', $item->body) }}</textarea>
                    <p class="mt-1 text-xs text-gray-500"><span x-text="text.length"></span> characters. Saving a change creates version {{ $item->version + 1 }} and needs review again.</p></div>
                <x-dm.btn>Save</x-dm.btn>
            </form>
        </x-dm.card>
        <div class="space-y-6">
            <x-dm.card title="Platform preview" subtitle="Character limits per channel">
                <div class="space-y-2">
                    @foreach (config('digital.caption_limits') as $p => $limit)
                        <div class="flex items-center justify-between text-sm"><span>{{ dm_platform($p) }}</span><span :class="text.length > {{ $limit }} ? 'font-semibold text-red-700' : 'text-gray-500'" x-text="text.length + ' / {{ $limit }}'"></span></div>
                    @endforeach
                </div>
                <div class="mt-4 rounded-lg border border-gray-200 p-3"><p class="text-xs font-semibold text-gray-500">MbunieHub</p><p class="mt-1 whitespace-pre-line text-sm" x-text="text.length > 280 ? text.slice(0, 280) + '…' : text"></p></div>
            </x-dm.card>
            <x-dm.card title="Revision history" flush>
                @foreach ($item->versions->sortByDesc('version') as $v)
                    <details class="border-b border-gray-100 px-5 py-2.5 text-sm last:border-0"><summary class="cursor-pointer">v{{ $v->version }} · {{ $v->user?->name }} · {{ $v->created_at?->format('d M H:i') }}</summary><p class="mt-2 whitespace-pre-line text-xs text-gray-600">{{ $v->body }}</p></details>
                @endforeach
            </x-dm.card>
        </div>
    </div>
</x-dm.layout>
