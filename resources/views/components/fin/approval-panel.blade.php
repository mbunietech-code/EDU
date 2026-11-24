@props(['doc'])
@php
    $history = $doc->approvals()->with(['requester', 'decider'])->get();
    $pending = $history->firstWhere('status', 'pending');
    [$canDecide, $why] = $pending ? app(\App\Finance\Services\ApprovalService::class)->check(auth()->user(), $pending) : [false, ''];
@endphp
<x-fin.card title="Approval" subtitle="Maker-checker: the person who prepares a document cannot approve it.">
    @if ($pending)
        <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p class="font-medium">Waiting for approval · {{ fin_money($pending->amount) }}</p>
            <p class="mt-0.5 text-xs">Requested by {{ $pending->requester?->name ?? 'System' }} {{ $pending->requested_at?->diffForHumans() }}. Needs <code class="text-[11px]">{{ $pending->required_permission }}</code>.</p>
        </div>
        @if ($canDecide)
            <form method="POST" action="{{ route('fin.approvals.decide', $pending) }}" class="mt-4 space-y-3">
                @csrf
                <x-fin.field label="Comment" name="comment" type="textarea" placeholder="Required when you return or reject" />
                <div class="flex flex-wrap gap-2">
                    <x-fin.btn variant="success" icon="tick" name="action" value="approve">Approve</x-fin.btn>
                    <x-fin.btn variant="secondary" icon="return" name="action" value="return">Return for changes</x-fin.btn>
                    <x-fin.btn variant="danger" icon="ban" name="action" value="reject" data-confirm="Reject this document? This cannot be undone.">Reject</x-fin.btn>
                </div>
            </form>
        @else
            <p class="mt-3 flex items-start gap-2 text-xs text-gray-600"><x-fin.icon name="lock" class="mt-0.5 h-3.5 w-3.5 shrink-0" />{{ $why }}</p>
        @endif
    @endif

    @if ($history->isEmpty())
        <p class="text-sm text-gray-500">Not sent for approval yet.</p>
    @else
        <ol class="{{ $pending ? 'mt-5' : '' }} space-y-3">
            @foreach ($history as $h)
                <li class="flex gap-3 text-sm">
                    <span class="mt-1 h-2 w-2 shrink-0 rounded-full {{ ['approved' => 'bg-emerald-500', 'rejected' => 'bg-red-500', 'returned' => 'bg-orange-500', 'pending' => 'bg-amber-500'][$h->status] ?? 'bg-gray-400' }}"></span>
                    <div class="min-w-0">
                        <p class="text-gray-900"><x-fin.badge :status="$h->status" /> <span class="ml-1 text-gray-600">{{ fin_money($h->amount) }}</span></p>
                        <p class="mt-0.5 text-xs text-gray-500">
                            Requested by {{ $h->requester?->name ?? 'System' }} · {{ $h->requested_at?->format('d M Y H:i') }}
                            @if ($h->decided_at) <br>{{ ucfirst($h->status) }} by {{ $h->decider?->name ?? 'Rule' }} · {{ $h->decided_at->format('d M Y H:i') }} @endif
                        </p>
                        @if ($h->comment)<p class="mt-1 rounded-md bg-gray-50 px-2 py-1 text-xs text-gray-700">“{{ $h->comment }}”</p>@endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</x-fin.card>
