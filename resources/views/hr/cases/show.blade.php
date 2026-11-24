<x-hr.layout :title="$case->code" module="cases" :crumbs="[$case->code => null]">
    <x-hr.page-head :title="$case->code.' · '.ucfirst($case->category)" :subtitle="'Priority '.$case->priority.' · owner '.($case->owner?->name ?? '—').' · opened '.$case->created_at->format('d M Y')">
        <x-hr.badge :status="$case->status === 'closed' ? 'closed' : 'issued'" :label="$case->status" />
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-hr.card title="Summary"><p class="whitespace-pre-line text-sm text-gray-700">{{ $case->summary }}</p>
                @if ($case->resolution)<p class="mt-4 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900"><strong>Resolution:</strong> {{ $case->resolution }}</p>@endif</x-hr.card>
            <x-hr.card title="Case notes" flush>
                @if ($case->status !== 'closed')<form method="POST" action="{{ route('hr.cases.notes', $case) }}" class="flex gap-2 border-b border-gray-100 p-5">@csrf<textarea name="note" required rows="2" class="flex-1 rounded-lg border-gray-300 text-sm" placeholder="Add a note (encrypted)" aria-label="Note"></textarea><x-hr.btn>Add</x-hr.btn></form>@endif
                @forelse ($case->notes as $n)<div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0"><p class="text-xs text-gray-500">{{ $n->created_at->format('d M Y H:i') }} · {{ $n->user?->name }}</p><p class="mt-1 whitespace-pre-line">{{ $n->note }}</p></div>@empty<p class="px-5 py-4 text-sm text-gray-500">No notes yet.</p>@endforelse
            </x-hr.card>
        </div>
        <div class="space-y-6">
            <x-hr.card title="People"><dl class="space-y-2 text-sm"><div><dt class="text-xs text-gray-500">Person concerned</dt><dd>{{ $case->subject?->fullName() ?? '—' }}</dd></div><div><dt class="text-xs text-gray-500">Investigator</dt><dd>{{ $case->investigator?->name ?? 'Not assigned' }}</dd></div><div><dt class="text-xs text-gray-500">Due</dt><dd>{{ hr_date($case->due_on) }}</dd></div></dl></x-hr.card>
            @if ($case->status !== 'closed')
                <x-hr.card title="Assign investigator"><form method="POST" action="{{ route('hr.cases.assign', $case) }}" class="space-y-3">@csrf<x-hr.field label="Investigator" name="investigator_user_id" :options="$officers" /><x-hr.btn variant="secondary" class="w-full">Assign</x-hr.btn></form></x-hr.card>
                <x-hr.card title="Close case"><form method="POST" action="{{ route('hr.cases.close', $case) }}" class="space-y-3">@csrf<x-hr.field label="Resolution" name="resolution" type="textarea" required /><x-hr.btn variant="danger" class="w-full" data-confirm="Close this case?">Close case</x-hr.btn></form></x-hr.card>
            @endif
        </div>
    </div>
</x-hr.layout>
