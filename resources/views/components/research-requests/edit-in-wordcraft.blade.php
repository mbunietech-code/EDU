@props(['rr', 'file'])
@if (strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)) === 'docx' && auth()->user()?->can('documents.manage') && auth()->user()?->can('research_requests.manage'))
    <form method="POST" action="{{ route('admin.research-requests.file.edit', [$rr, $file]) }}" class="mt-1">
        @csrf
        <button type="submit" class="text-xs font-medium text-indigo-700 hover:underline" title="Opens a copy in the team's Word-like editor. The original file on the request stays as it is.">Edit a copy in WordCraft</button>
    </form>
@endif
