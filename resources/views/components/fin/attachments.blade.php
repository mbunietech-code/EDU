@props(['owner', 'title' => 'Supporting documents'])
@php $files = $owner->attachments()->with('uploader')->get(); @endphp
<x-fin.card :title="$title" subtitle="PDF, image, CSV, XLSX or DOCX, up to 5 MB each.">
    @forelse ($files as $f)
        <div class="flex items-center gap-3 border-b border-gray-100 py-2 text-sm last:border-0">
            <x-fin.icon name="paperclip" class="h-4 w-4 shrink-0 text-gray-400" />
            <a href="{{ route('fin.attachments.download', $f) }}" class="min-w-0 flex-1 truncate font-medium text-indigo-600 hover:text-indigo-800">{{ $f->original_name }}</a>
            <span class="shrink-0 text-xs text-gray-500">{{ $f->sizeLabel() }} · {{ $f->uploader?->name }}</span>
        </div>
    @empty
        <p class="text-sm text-gray-500">No documents attached.</p>
    @endforelse
    @if (fin_can('finance.prepare'))
        <form method="POST" action="{{ route('fin.attachments.store', [$owner::ATTACH_TYPE, $owner->getKey()]) }}" enctype="multipart/form-data" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center">
            @csrf
            <input type="file" name="file" required class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200">
            <x-fin.btn variant="secondary" icon="upload" size="sm">Attach</x-fin.btn>
        </form>
    @endif
</x-fin.card>
