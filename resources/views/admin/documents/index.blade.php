<x-layouts.admin title="Documents" header="Documents">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Documents</h1>
            <p class="mt-1 text-sm text-gray-500">Write and edit Word documents in the browser. Every save is kept as a version, and your work is saved automatically.</p>
        </div>
    </div>

    @unless ($installed)
        <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            <strong>The editor is not installed on this server yet.</strong>
            Run <code class="rounded bg-white px-1.5 py-0.5">php artisan wordcraft:install</code> once. It downloads the official WordCraft release and checks its checksum before using it.
        </div>
    @endunless

    <div class="mt-6 grid gap-4 lg:grid-cols-2">
        <form method="POST" action="{{ route('admin.documents.store') }}" class="mbui-card space-y-3 p-5">
            @csrf
            <h2 class="mbui-section-label">New blank document</h2>
            <div>
                <label class="mbui-label" for="nd_title">Title</label>
                <input id="nd_title" name="title" maxlength="180" class="mbui-input mt-1" placeholder="e.g. Chapter 1 draft" value="{{ old('title') }}">
            </div>
            <x-mbui.button type="submit">Create and open</x-mbui.button>
        </form>

        <form method="POST" action="{{ route('admin.documents.store') }}" enctype="multipart/form-data" class="mbui-card space-y-3 p-5">
            @csrf
            <h2 class="mbui-section-label">Open a Word file</h2>
            <div>
                <label class="mbui-label" for="nd_file">A .docx file <span class="font-normal text-gray-400">(up to {{ config('wordcraft.max_upload_mb') }} MB)</span></label>
                <input id="nd_file" type="file" name="file" required accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                    class="mt-1 block max-w-full text-sm text-gray-600 file:mr-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm file:font-medium">
                <x-input-error :messages="$errors->get('file')" class="mt-1" />
            </div>
            <x-mbui.button type="submit">Upload and open</x-mbui.button>
        </form>
    </div>

    <div class="mt-8">
        <x-mbui.table :title="'Your documents'">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50">
                    <th class="mbui-th">Title</th>
                    <th class="mbui-th">Owner</th>
                    <th class="mbui-th">Version</th>
                    <th class="mbui-th">Last saved</th>
                    <th class="mbui-th"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                @forelse ($documents as $d)
                    <tr>
                        <td class="mbui-td"><a href="{{ route('admin.documents.show', $d) }}" class="mbui-anchor font-medium">{{ $d->title }}</a></td>
                        <td class="mbui-td">{{ $d->owner->name ?? 'Removed user' }}</td>
                        <td class="mbui-td">v{{ $d->current_version }} <span class="text-xs text-gray-400">{{ number_format($d->size / 1024, 0) }} KB</span></td>
                        <td class="mbui-td text-sm text-gray-500">{{ $d->last_saved_at?->diffForHumans() ?? 'never' }}@if ($d->lastSavedBy) by {{ $d->lastSavedBy->name }}@endif</td>
                        <td class="mbui-td text-right"><a href="{{ route('admin.documents.show', $d) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="mbui-td text-center text-gray-400">No documents yet. Create one above.</td></tr>
                @endforelse
            </tbody>
        </x-mbui.table>
        <div class="mt-4">{{ $documents->links() }}</div>
    </div>
</x-layouts.admin>
