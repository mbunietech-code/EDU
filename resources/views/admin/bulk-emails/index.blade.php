<x-layouts.admin title="Bulk Email" header="Bulk Email">

    <div class="mbui-page-header">
        <div>
            <h1 class="mbui-title">Bulk Email</h1>
            <p class="mt-1 text-sm text-gray-500">Write once, choose who gets it. Emails go out {{ $perMinute }} a minute so the mail server is not overloaded.</p>
        </div>
        <x-mbui.btn-link :href="route('admin.bulk-emails.create')">New email</x-mbui.btn-link>
    </div>

    <div class="mt-6 space-y-3">
        @forelse ($campaigns as $c)
            @php($counts = $c->counts())
            <a href="{{ route('admin.bulk-emails.show', $c) }}" class="mbui-card block p-4 hover:border-indigo-300">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="font-semibold text-gray-900 [overflow-wrap:anywhere]">{{ $c->subject }}</p>
                    <x-mbui.badge :appearance="['sending' => 'warning', 'paused' => 'danger', 'done' => 'success', 'cancelled' => 'neutral'][$c->status] ?? 'neutral'">{{ \App\Models\BulkEmail::STATUSES[$c->status] ?? $c->status }}</x-mbui.badge>
                </div>
                <p class="mt-1 text-sm text-gray-500">{{ $c->audience }}</p>
                <p class="mt-1 text-xs text-gray-500">{{ $counts['sent'] }} of {{ $counts['total'] }} sent @if ($counts['failed']) · {{ $counts['failed'] }} failed @endif · {{ $c->creator?->name ?? 'Someone' }} · {{ $c->created_at->format('d M Y, H:i') }}</p>
            </a>
        @empty
            <p class="mbui-card p-6 text-center text-sm text-gray-500">No bulk email yet.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $campaigns->links() }}</div>

</x-layouts.admin>
