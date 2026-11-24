<x-dm.layout title="Brand assets" module="assets">
    <x-dm.page-head no="14" title="Brand & digital assets" subtitle="Brand guidelines, media library, templates and licences. Separate from staff IT equipment (that lives in HR).">
        @if (dm_can('digital.content.create'))<x-dm.btn icon="upload" type="button" x-data x-on:click="$dispatch('open-modal', 'upload')">Upload</x-dm.btn>@endif
    </x-dm.page-head>
    @if ($expiring)<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $expiring }} asset licence(s) expire within 30 days. Renew them or stop using the files.</div>@endif
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
        <x-dm.card title="Folders" flush>
            <a href="{{ route('dm.assets.index') }}" class="flex justify-between border-b border-gray-100 px-5 py-2.5 text-sm {{ ! $folder && ! $archived ? 'font-semibold text-indigo-700' : 'hover:bg-gray-50' }}"><span>All files</span><span>{{ $folders->sum() }}</span></a>
            @foreach ($folders as $f => $n)<a href="{{ route('dm.assets.index', ['folder' => $f]) }}" class="flex justify-between border-b border-gray-100 px-5 py-2.5 text-sm {{ $folder === $f ? 'font-semibold text-indigo-700' : 'hover:bg-gray-50' }}"><span>{{ $f }}</span><span>{{ $n }}</span></a>@endforeach
            <a href="{{ route('dm.assets.index', ['archived' => 1]) }}" class="flex justify-between px-5 py-2.5 text-sm {{ $archived ? 'font-semibold text-indigo-700' : 'text-gray-500 hover:bg-gray-50' }}"><span>Archive and old versions</span></a>
        </x-dm.card>
        <div class="lg:col-span-3">
            <form method="GET" class="fin-filter mb-4">@if ($folder)<input type="hidden" name="folder" value="{{ $folder }}">@endif @if ($archived)<input type="hidden" name="archived" value="1">@endif
                <input name="q" value="{{ request('q') }}" placeholder="Title, tag or reference" class="rounded-lg border-gray-300 text-sm" aria-label="Search assets">
                <select name="kind" class="rounded-lg border-gray-300 text-sm" aria-label="Type"><option value="">All types</option>@foreach (['image', 'video', 'logo', 'template', 'guideline', 'document'] as $k)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ ucfirst($k) }}</option>@endforeach</select>
                <x-dm.btn variant="secondary" size="sm">Filter</x-dm.btn></form>
            @if ($assets->isEmpty())
                <x-dm.card><x-dm.empty title="No files here" icon="cube" /></x-dm.card>
            @else
                <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
                    @foreach ($assets as $a)
                        <div class="flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-white" x-data="{ edit: false }">
                            @if (str_starts_with((string) $a->mime, 'image/') && $a->mime !== 'image/svg+xml')<img src="{{ route('dm.assets.file', $a) }}" alt="{{ $a->title }}" class="aspect-video w-full bg-gray-100 object-cover" loading="lazy">
                            @else<div class="flex aspect-video items-center justify-center bg-gray-100"><span class="text-xs font-semibold uppercase text-gray-500">{{ $a->kind }}</span></div>@endif
                            <div class="flex flex-1 flex-col p-3">
                                <p class="truncate text-sm font-medium" title="{{ $a->title }}">{{ $a->title }}</p>
                                <p class="text-[11px] text-gray-500">{{ $a->code }} · v{{ $a->version }} · {{ number_format($a->size / 1024) }} KB</p>
                                <p class="mt-1 text-[11px] text-gray-600">{{ $a->usage_rights }}</p>
                                @if ($a->license_expires_on)<p class="text-[11px] {{ $a->license_expires_on->lte(today()->addDays(30)) ? 'font-semibold text-red-700' : 'text-gray-500' }}">Licence to {{ $a->license_expires_on->format('d M Y') }}</p>@endif
                                <div class="mt-1 flex flex-wrap gap-1">@foreach ($a->tags ?? [] as $t)<span class="rounded bg-gray-100 px-1.5 text-[10px] text-gray-600">{{ $t }}</span>@endforeach</div>
                                <div class="mt-auto flex flex-wrap gap-2 pt-2 text-xs">
                                    <a class="fin-link" href="{{ route('dm.assets.file', ['asset' => $a, 'download' => 1]) }}">Download</a>
                                    @if (dm_can('digital.content.create'))<button type="button" class="fin-link" @click="edit = !edit">Details</button>
                                        <form method="POST" action="{{ route('dm.assets.archive', $a) }}">@csrf<button class="text-gray-500 hover:text-gray-800">{{ $a->status === 'archived' ? 'Restore' : 'Archive' }}</button></form>@endif
                                </div>
                                @if (dm_can('digital.content.create'))
                                    <div x-show="edit" x-cloak class="mt-2 space-y-2 border-t border-gray-100 pt-2">
                                        <form method="POST" action="{{ route('dm.assets.tags', $a) }}" class="space-y-1.5">@csrf
                                            <input name="tags" value="{{ collect($a->tags)->join(', ') }}" placeholder="Tags" class="block w-full rounded border-gray-300 py-1 text-xs" aria-label="Tags">
                                            <input name="usage_rights" required value="{{ $a->usage_rights }}" class="block w-full rounded border-gray-300 py-1 text-xs" aria-label="Usage rights">
                                            <input type="date" name="license_expires_on" value="{{ $a->license_expires_on?->toDateString() }}" class="block w-full rounded border-gray-300 py-1 text-xs" aria-label="Licence expiry">
                                            <x-dm.btn size="sm" variant="secondary">Save</x-dm.btn></form>
                                        @if ($a->status === 'active')<form method="POST" action="{{ route('dm.assets.version', $a) }}" enctype="multipart/form-data" class="space-y-1.5">@csrf<input type="file" name="file" required class="block w-full text-[11px]" aria-label="New version"><x-dm.btn size="sm" variant="secondary">Upload new version</x-dm.btn></form>@endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
                @if ($assets->hasPages())<div class="mt-4">{{ $assets->links() }}</div>@endif
            @endif
        </div>
    </div>
    @if (dm_can('digital.content.create'))
        <x-dm.modal name="upload" title="Upload asset" :show="request('new') == 1">
            <form method="POST" action="{{ route('dm.assets.store') }}" enctype="multipart/form-data" class="space-y-4">@csrf
                <x-dm.field label="File" name="file" type="file" required hint="Images, video, PDF, design files up to 20 MB" />
                <x-dm.field label="Title" name="title" required />
                <div class="grid grid-cols-2 gap-3"><x-dm.field label="Folder" name="folder" required :value="$folder ?? 'Media'" placeholder="Logos, Campaign photos…" /><x-dm.field label="Type" name="kind" :options="['image' => 'Image', 'video' => 'Video', 'logo' => 'Logo', 'template' => 'Template', 'guideline' => 'Brand guideline', 'document' => 'Document']" /></div>
                <x-dm.field label="Usage rights / licence" name="usage_rights" required placeholder="Own photo · Stock licence #… · Partner logo with permission" />
                <div class="grid grid-cols-2 gap-3"><x-dm.field label="Licence expires" name="license_expires_on" type="date" /><x-dm.field label="Tags" name="tags" placeholder="campus, students" /></div>
                <div class="flex justify-end"><x-dm.btn>Upload</x-dm.btn></div></form>
        </x-dm.modal>
    @endif
</x-dm.layout>
