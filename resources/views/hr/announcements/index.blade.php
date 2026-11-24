<x-hr.layout title="Announcements" module="announcements">
    <x-hr.page-head no="19" title="Announcements" subtitle="Company news by audience, with read and acknowledgement tracking. Shown inside the HR app only, never emailed or texted.">
        @if ($manage)<x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'announce')">New announcement</x-hr.btn>@endif
    </x-hr.page-head>
    @if ($manage)<x-hr.tabs :active="$tab" :tabs="['all' => 'All', 'drafts' => 'Drafts & scheduled', 'feed' => 'My feed']" />@endif
    @php $deptNames = collect($departments); $audLabel = fn ($a) => match ($a->audience) { 'department' => 'Department: '.($deptNames[$a->audience_value] ?? $a->audience_value), 'worker_type' => config('hr.worker_types.'.$a->audience_value, $a->audience_value), default => 'Everyone' }; @endphp
    <div class="space-y-4">
        @forelse ($list as $a)
            @php $st = $stats[$a->id]; $mine = $st['mine']; @endphp
            <x-hr.card>
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2"><h3 class="text-base font-semibold">{{ $a->title }}</h3>
                            @if ($manage)<x-hr.badge :status="$a->status === 'published' ? 'active' : ($a->status === 'scheduled' ? 'scheduled' : 'draft')" :label="$a->status" />@endif
                            @if ($a->requires_ack)<x-hr.badge status="pending" label="Acknowledge" />@endif
                            @if ($me && ! $mine && $a->status === 'published')<x-hr.badge status="issued" label="New" />@endif</div>
                        <p class="mt-0.5 text-xs text-gray-500">{{ $audLabel($a) }} · {{ $a->publish_at ? $a->publish_at->format('d M Y H:i') : 'not published' }}</p>
                    </div>
                    @if ($manage)
                        <div class="flex shrink-0 items-center gap-2 text-xs text-gray-600">
                            <span>{{ $st['read'] }}/{{ $st['audience'] }} read</span>@if ($a->requires_ack)<span>· {{ $st['ack'] }} acknowledged</span>@endif
                            @if ($a->status === 'draft')<form method="POST" action="{{ route('hr.announcements.publish', $a) }}">@csrf<x-hr.btn size="sm">Publish</x-hr.btn></form>@endif
                            @if ($a->status !== 'archived')<form method="POST" action="{{ route('hr.announcements.archive', $a) }}" data-confirm="Archive this announcement?">@csrf<x-hr.btn size="sm" variant="ghost">Archive</x-hr.btn></form>@endif
                        </div>
                    @endif
                </div>
                <div class="mt-3 whitespace-pre-line text-sm text-gray-700">{{ $a->body }}</div>
                @if ($me && $a->status === 'published')
                    <div class="mt-4 flex items-center gap-3 border-t border-gray-100 pt-3">
                        @if ($a->requires_ack && ! $mine?->acknowledged_at)
                            <form method="POST" action="{{ route('hr.announcements.read', $a) }}">@csrf<input type="hidden" name="ack" value="1"><x-hr.btn size="sm" icon="tick">I have read and understood</x-hr.btn></form>
                        @elseif (! $mine)
                            <form method="POST" action="{{ route('hr.announcements.read', $a) }}">@csrf<x-hr.btn size="sm" variant="secondary">Mark as read</x-hr.btn></form>
                        @else
                            <span class="text-xs text-emerald-700">{{ $mine->acknowledged_at ? 'Acknowledged '.$mine->acknowledged_at->format('d M Y') : 'Read '.$mine->read_at?->format('d M Y') }}</span>
                        @endif
                    </div>
                @endif
            </x-hr.card>
        @empty
            <x-hr.card><x-hr.empty title="No announcements" icon="megaphone" /></x-hr.card>
        @endforelse
    </div>
    @if ($manage)
        <x-hr.modal name="announce" title="New announcement" width="max-w-2xl" :show="request('new') == 1">
            <form method="POST" action="{{ route('hr.announcements.store') }}" class="space-y-4" x-data="{ aud: '{{ old('audience', 'all') }}' }">@csrf
                <x-hr.field label="Title" name="title" required />
                <x-hr.field label="Message" name="body" type="textarea" required />
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div><label class="mb-1 block text-sm font-medium text-gray-700">Audience</label><select name="audience" x-model="aud" class="block w-full rounded-lg border-gray-300 text-sm"><option value="all">Everyone</option><option value="department">A department</option><option value="worker_type">A worker type</option></select></div>
                    <div x-show="aud === 'department'" x-cloak><label class="mb-1 block text-sm font-medium text-gray-700">Department</label><select name="audience_value" :disabled="aud !== 'department'" class="block w-full rounded-lg border-gray-300 text-sm">@foreach ($departments as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></div>
                    <div x-show="aud === 'worker_type'" x-cloak><label class="mb-1 block text-sm font-medium text-gray-700">Worker type</label><select name="audience_value" :disabled="aud !== 'worker_type'" class="block w-full rounded-lg border-gray-300 text-sm">@foreach (config('hr.worker_types') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2"><x-hr.field label="Publish at (blank = now)" name="publish_at" type="datetime-local" />
                    <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="checkbox" name="requires_ack" value="1" class="rounded border-gray-300 text-indigo-600"> Requires acknowledgement</label></div>
                @error('audience_value')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <div class="flex justify-end gap-2"><x-hr.btn variant="secondary" name="after" value="draft">Save draft</x-hr.btn><x-hr.btn name="after" value="publish">Publish</x-hr.btn></div>
            </form>
        </x-hr.modal>
    @endif
</x-hr.layout>
