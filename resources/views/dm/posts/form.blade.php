@php
    $editing = $post->exists;
    $limits = $channels->mapWithKeys(fn ($c) => [$c->id => config('digital.caption_limits.'.$c->platform, 5000)]);
    $selected = old('channel_ids', $post->channel_ids ?? []);
    $state = ['caption' => old('caption', $post->caption ?? ''), 'tags' => old('hashtags', $post->hashtags ?? ''), 'sel' => array_map('intval', (array) $selected)];
@endphp
<x-dm.layout :title="$editing ? 'Edit '.$post->code : 'New post'" module="posts" :crumbs="[$editing ? $post->code : 'New post' => null]">
    <x-dm.page-head :title="$editing ? 'Edit post' : 'Create post'" :subtitle="$editing ? $post->code.' · version '.$post->version.(in_array($post->status, ['approved', 'scheduled']) ? ' · changing the text sends it back for approval' : '') : 'Write once, pick channels, check the preview, then send for review.'" />
    <form method="POST" action="{{ $editing ? route('dm.posts.update', $post) : route('dm.posts.store') }}" class="grid grid-cols-1 gap-6 lg:grid-cols-3"
          x-data="{ caption: {{ json_encode($state['caption']) }}, tags: {{ json_encode($state['tags']) }}, sel: {{ json_encode($state['sel']) }}, limits: {{ json_encode($limits) }},
                    get len() { return (this.caption + (this.tags ? ' ' + this.tags : '')).length }, get limit() { const l = this.sel.map(id => this.limits[id]).filter(Boolean); return l.length ? Math.min(...l) : null } }">
        @csrf @if ($editing) @method('PUT') @endif
        <div class="space-y-6 lg:col-span-2">
            <x-dm.card title="Content">
                <div class="space-y-4">
                    <x-dm.field label="Internal title" name="title" required :value="$post->title" placeholder="Course launch teaser" />
                    <div><label for="caption" class="mb-1 block text-sm font-medium text-gray-700">Caption</label>
                        <textarea id="caption" name="caption" rows="7" x-model="caption" class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500 @error('caption') border-red-400 @enderror"></textarea>
                        @error('caption')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror</div>
                    <div><label for="hashtags" class="mb-1 block text-sm font-medium text-gray-700">Hashtags</label>
                        <input id="hashtags" name="hashtags" x-model="tags" class="block w-full rounded-lg border-gray-300 text-sm" placeholder="#MbunieHub #Elimu">
                        @if ($hashtagSets->isNotEmpty())<div class="mt-2 flex flex-wrap gap-1.5">@foreach ($hashtagSets as $h)<button type="button" class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-700 hover:bg-indigo-50" @click="tags = {{ json_encode($h->body) }}">{{ $h->title }}</button>@endforeach</div>@endif</div>
                    <p class="text-xs" :class="limit && len > limit ? 'font-semibold text-red-700' : 'text-gray-500'"><span x-text="len"></span> characters<span x-show="limit"> · shortest limit for the chosen channels: <span x-text="limit"></span></span></p>
                </div>
            </x-dm.card>
            <x-dm.card title="Channels">
                @if ($channels->isEmpty())<p class="text-sm text-gray-500">Add social accounts first on <a class="fin-link" href="{{ route('dm.channels.index') }}">Social Media Accounts</a>.</p>@endif
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach ($channels as $c)
                        <label class="flex items-center gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm hover:bg-gray-50 {{ $c->status === 'disconnected' ? 'opacity-60' : '' }}">
                            <input type="checkbox" name="channel_ids[]" value="{{ $c->id }}" x-model.number="sel" class="rounded border-gray-300 text-indigo-600">
                            <span><span class="font-medium">{{ $c->name }}</span><span class="block text-xs text-gray-500">{{ dm_platform($c->platform) }}{{ $c->status === 'disconnected' ? ' · disconnected' : '' }}</span></span>
                        </label>
                    @endforeach
                </div>
                @error('channel_ids')<p class="mt-2 text-xs text-red-600">{{ $message }}</p>@enderror
            </x-dm.card>
        </div>
        <div class="space-y-6">
            <x-dm.card title="Details">
                <div class="space-y-4">
                    <x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" :value="$post->campaign_id" />
                    <x-dm.field label="Media" name="asset_id" :options="$assets->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->title])->all()" blank="None" :value="$post->asset_id" hint="Instagram, TikTok and YouTube need media." />
                    <x-dm.field label="Planned time (Africa/Dar_es_Salaam)" name="scheduled_at" type="datetime-local" :value="$post->scheduled_at?->format('Y-m-d\TH:i')" hint="Final scheduling happens after approval." />
                </div>
            </x-dm.card>
            <x-dm.card title="Preview">
                <div class="rounded-lg border border-gray-200 p-3">
                    <div class="flex items-center gap-2"><span class="flex h-8 w-8 items-center justify-center rounded-full bg-indigo-600 text-xs font-bold text-white">M</span><span class="text-sm font-semibold">MbunieHub</span></div>
                    <p class="mt-2 whitespace-pre-line text-sm" x-text="caption || 'Your caption appears here.'"></p>
                    <p class="mt-1 text-sm text-indigo-700" x-text="tags"></p>
                </div>
            </x-dm.card>
            <div class="flex flex-col gap-2">
                <x-dm.btn name="after" value="draft" variant="secondary">Save draft</x-dm.btn>
                <x-dm.btn name="after" value="submit" icon="check">Save and submit for review</x-dm.btn>
                <a href="{{ $editing ? route('dm.posts.show', $post) : route('dm.posts.index') }}" class="text-center text-sm text-gray-500 hover:text-gray-700">Cancel</a>
            </div>
        </div>
    </form>
</x-dm.layout>
