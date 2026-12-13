<x-hr.layout title="Approvals" module="approvals">
    <x-hr.page-head no="16" title="Requests & approvals" subtitle="One inbox for leave, overtime, corrections, timesheets, payroll and staff requests. You can never approve your own request.">
        <x-hr.btn variant="secondary" icon="switch" type="button" x-data x-on:click="$dispatch('open-modal', 'delegate')">Delegate</x-hr.btn>
        <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'request')">New request</x-hr.btn>
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-hr.kpi label="Waiting for you" :value="$stats['pending']" :tone="$stats['pending'] ? 'warn' : 'default'" hint="Inbox" />
        <x-hr.kpi label="Decided today" :value="$stats['today']" hint="All approvers" />
        <x-hr.kpi label="Info requested from you" :value="$stats['info']" :tone="$stats['info'] ? 'warn' : 'default'" hint="Reply and resubmit" />
    </div>
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['inbox' => 'Inbox ('.$stats['pending'].')', 'mine' => 'My requests', 'history' => 'History', 'delegations' => 'Delegations']" /></div>

    @if ($tab === 'inbox')
        <form method="GET" class="fin-filter mb-4"><input type="hidden" name="tab" value="inbox">
            <select name="type" class="rounded-lg border-gray-300 text-sm" aria-label="Type" onchange="this.form.submit()"><option value="">All types</option>@foreach ($types as $k => $v)<option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>@endforeach</select>
        </form>
        <x-hr.card flush>
            @forelse ($inbox as $a)
                <div class="flex flex-col gap-3 border-b border-gray-100 px-5 py-4 last:border-0 lg:flex-row lg:items-center" x-data="{ open: false }">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium">{{ $a->title }}</p>
                        <p class="text-xs text-gray-500">{{ $types[$a->approvable_type] ?? $a->approvable_type }} · from {{ $a->requester?->name ?? 'system' }}{{ $a->subject ? ' · for '.$a->subject->fullName() : '' }} · {{ $a->created_at->diffForHumans() }}{{ $a->delegated_from_user_id ? ' · delegated to you' : '' }}</p>
                        @if ($a->comment)<p class="mt-1 text-xs text-gray-600">“{{ $a->comment }}”</p>@endif
                        @if (isset($diffs[$a->id]))
                            <ul class="mt-2 space-y-1 text-xs [overflow-wrap:anywhere]">
                                @foreach ($diffs[$a->id] as [$label, $now, $asked])
                                    <li><span class="font-semibold text-gray-700">{{ $label }}:</span> <span class="text-gray-500">{{ $now ?? '(empty)' }}</span> &rarr; <span class="font-semibold text-gray-900">{{ $asked ?? '(empty)' }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    @if ((int) $a->requested_by === (int) auth()->id())
                        <span class="text-xs text-gray-500">Your own request, another approver decides.</span>
                    @else
                        <form method="POST" action="{{ route('hr.approvals.decide', $a) }}" class="flex flex-wrap items-center gap-2">@csrf
                            <input name="comment" placeholder="Comment (needed to reject or ask)" class="w-full rounded-lg border-gray-300 text-xs sm:w-56" aria-label="Comment">
                            <x-hr.btn size="sm" variant="success" name="action" value="approve">Approve</x-hr.btn>
                            <x-hr.btn size="sm" variant="secondary" name="action" value="info">Ask info</x-hr.btn>
                            <x-hr.btn size="sm" variant="danger" name="action" value="reject" data-confirm="Reject this request?">Reject</x-hr.btn>
                        </form>
                    @endif
                </div>
            @empty
                <x-hr.empty title="Inbox clear" icon="tick">Nothing is waiting for your decision.</x-hr.empty>
            @endforelse
        </x-hr.card>
    @elseif ($tab === 'mine')
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Request</th><th>Type</th><th>Approver</th><th>Submitted</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse ($mine as $a)<tr><td>{{ $a->title }}@if ($a->comment)<p class="text-xs text-gray-500">{{ $a->comment }}</p>@endif</td><td>{{ $types[$a->approvable_type] ?? $a->approvable_type }}</td><td>{{ $a->decider?->name ?? $a->assignee?->name ?? 'HR team' }}</td><td>{{ $a->created_at->format('d M Y') }}</td>
                <td><x-hr.badge :status="$a->status" :label="str_replace('_', ' ', $a->status)" /></td>
                <td>@if ($a->status === 'info_requested' && (int) $a->requested_by === (int) auth()->id())<form method="POST" action="{{ route('hr.approvals.resubmit', $a) }}">@csrf<x-hr.btn size="sm" variant="secondary">Resubmit</x-hr.btn></form>@endif</td></tr>
            @empty<tr><td colspan="6" class="text-gray-500">You have not submitted anything yet.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @elseif ($tab === 'history')
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Request</th><th>Requested by</th><th>Decided by</th><th>When</th><th>Status</th></tr></thead><tbody>
            @forelse ($history as $a)<tr><td>{{ $a->title }}@if ($a->comment)<p class="text-xs text-gray-500">{{ $a->comment }}</p>@endif</td><td>{{ $a->requester?->name ?? 'system' }}</td><td>{{ $a->decider?->name ?? '—' }}</td><td>{{ $a->decided_at?->format('d M Y H:i') ?? '—' }}</td><td><x-hr.badge :status="$a->status" :label="str_replace('_', ' ', $a->status)" /></td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No decisions yet.</td></tr>@endforelse
        </tbody></table></div>
        @if ($history && $history->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $history->links() }}</div>@endif</x-hr.card>
    @else
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>From</th><th>To</th><th>Period</th><th>Reason</th><th>State</th></tr></thead><tbody>
            @forelse ($delegations as $d)@php $live = today()->between($d->starts_on, $d->ends_on); @endphp<tr><td>{{ $d->fromUser?->name }}</td><td>{{ $d->toUser?->name }}</td><td>{{ hr_date($d->starts_on) }} – {{ hr_date($d->ends_on) }}</td><td>{{ $d->reason ?? '—' }}</td><td><x-hr.badge :status="$live ? 'active' : 'closed'" :label="$live ? 'Active' : ($d->ends_on->lt(today()) ? 'Expired' : 'Upcoming')" /></td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No delegations.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @endif

    <x-hr.modal name="request" title="New staff request" :show="request('new') == 1">
        <form method="POST" action="{{ route('hr.requests.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Type" name="type" required :options="['contract_change' => 'Contract change', 'asset_issue' => 'Asset issue', 'letter' => 'Letter (employment, salary)', 'training' => 'Training request', 'other' => 'Other']" />
            <x-hr.field label="Subject" name="subject" required />
            <x-hr.field label="Details" name="details" type="textarea" />
            <p class="text-xs text-gray-500">Goes to your line manager first, then HR. For leave or overtime use those pages.</p>
            <div class="flex justify-end"><x-hr.btn>Submit</x-hr.btn></div></form>
    </x-hr.modal>
    <x-hr.modal name="delegate" title="Delegate my approvals">
        <form method="POST" action="{{ route('hr.delegations.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Delegate to" name="to_user_id" required :options="$users" blank="Choose…" />
            <div class="grid grid-cols-2 gap-3"><x-hr.field label="From" name="starts_on" type="date" required :value="today()->toDateString()" /><x-hr.field label="Until" name="ends_on" type="date" required /></div>
            <x-hr.field label="Reason" name="reason" placeholder="Annual leave" />
            <p class="text-xs text-gray-500">The delegate still cannot approve their own requests. Delegation ends automatically.</p>
            <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
    </x-hr.modal>
</x-hr.layout>
