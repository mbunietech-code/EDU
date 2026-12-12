<x-layouts.admin title="My supervised work" header="Research">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">My supervised work</h1>
            <p class="mt-1 text-sm text-gray-500">Research work given to you. Students are not named.</p>
        </div>
    </div>

    <div class="mt-6 space-y-3">
        @forelse ($requests as $rr)
            <a href="{{ route('admin.research-supervision.show', $rr) }}" class="mbui-card block p-4 hover:border-indigo-300">
                <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $rr->reference }} · {{ $rr->typeLabel() }} · {{ $rr->levelLabel() }}</p>
                <p class="mt-1 font-semibold text-gray-900 [overflow-wrap:anywhere]">{{ $rr->hideStudent($rr->title) }}</p>
                <p class="mt-1 text-sm text-gray-500">
                    {{ $rr->status === 'active' ? ($rr->stage?->name ?? 'Received') : $rr->statusLabel() }} · {{ $rr->progress }}%
                    @if ($rr->deadline) · Deadline {{ $rr->deadline->format('d M Y') }} @endif
                    @if (in_array($rr->id, $unseenIds, true)) · <span class="font-semibold text-indigo-600">New activity</span> @endif
                </p>
            </a>
        @empty
            <p class="mbui-card p-6 text-center text-sm text-gray-500">No work has been given to you yet.</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>

</x-layouts.admin>
