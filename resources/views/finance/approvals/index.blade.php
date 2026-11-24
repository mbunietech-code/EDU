<x-fin.layout title="Approvals & internal controls" module="approvals">
    <x-fin.page-head no="16" title="Approvals & internal controls" subtitle="Maker-checker and delegated authority: approval queue, decision history, approval matrix, limits, segregation of duties and exceptions." />

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-fin.kpi label="Waiting" :value="$queue->count()" :hint="$queue->where('can', true)->count().' you can decide'" :tone="$queue->count() ? 'warn' : 'default'" />
        <x-fin.kpi label="Decided today" :value="$decidedToday" />
        <x-fin.kpi label="Pending / alerts" :value="$openExceptions.' open exception(s)'" hint="Blocked self-approvals, limit breaches, reopened periods" :tone="$openExceptions ? 'bad' : 'default'" :href="route('fin.approvals.index', ['tab' => 'exceptions'])" />
    </div>

    <div class="mt-6">
        <x-fin.tabs :active="$tab" :tabs="['queue' => 'Approval queue', 'history' => 'Decision history', 'matrix' => 'Approval matrix', 'limits' => 'Spending limits', 'sod' => 'Segregation of duties', 'exceptions' => 'Exceptions']" />
    </div>

    @if (in_array($tab, ['queue', 'history']))
        <form method="GET" class="fin-filter">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="type" class="rounded-lg border-gray-300 text-sm" aria-label="Document type"><option value="">All document types</option>@foreach (config('finance.documents') as $k => $v)<option value="{{ $k }}" @selected($type === $k)>{{ $v }}</option>@endforeach</select>
            <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
        </form>
    @endif

    @if ($tab === 'queue')
        <x-fin.card flush>
            @if ($queue->isEmpty())
                <x-fin.empty title="Nothing waiting for approval" icon="check" />
            @else
                <div class="divide-y divide-gray-100">
                    @foreach ($queue as $q)
                        @php $a = $q['approval']; @endphp
                        <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-md bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">{{ $a->typeLabel() }}</span>
                                    @if ($a->isOverdue())<x-fin.badge status="overdue" label="Overdue" />@endif
                                    @if ($a->escalated)<x-fin.badge status="escalated" label="Escalated" />@endif
                                </div>
                                <p class="mt-1 truncate text-sm font-semibold text-gray-900">{{ $a->title }}</p>
                                <p class="text-xs text-gray-500">By {{ $a->requester?->name ?? 'System / integration' }} · {{ $a->requested_at?->diffForHumans() }} · needs {{ $a->required_permission }}</p>
                                @unless ($q['can'])<p class="mt-1 flex items-center gap-1 text-xs text-gray-500"><x-fin.icon name="lock" class="h-3 w-3" />{{ $q['why'] }}</p>@endunless
                            </div>
                            <p class="text-base font-semibold tabular-nums text-gray-900">{{ fin_money($a->amount) }}</p>
                            <div class="flex gap-2">
                                <x-fin.btn variant="secondary" size="sm" icon="eye" :href="route('fin.approvals.show', $a)">Review</x-fin.btn>
                                @if ($q['can'])
                                    <form method="POST" action="{{ route('fin.approvals.decide', $a) }}">@csrf<x-fin.btn size="sm" variant="success" icon="tick" name="action" value="approve" data-confirm="Approve {{ $a->title }}?">Approve</x-fin.btn></form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'history')
        <x-fin.card flush>
            @if ($history->isEmpty())
                <x-fin.empty title="No decisions yet" icon="clock" />
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Decided</th><th>Document</th><th>Type</th><th>Prepared by</th><th>Decided by</th><th>Decision</th><th>Comment</th><th class="num">Amount</th></tr></thead>
                        <tbody>
                        @foreach ($history as $h)
                            <tr><td>{{ $h->decided_at?->format('d M Y H:i') }}</td><td class="max-w-xs truncate"><a class="fin-link" href="{{ route('fin.approvals.show', ['approval' => $h, 'stay' => 1]) }}">{{ $h->title }}</a></td><td>{{ $h->typeLabel() }}</td><td>{{ $h->requester?->name ?? '—' }}</td><td>{{ $h->decider?->name ?? 'Rule' }}</td><td><x-fin.badge :status="$h->status" /></td><td class="max-w-xs truncate text-xs">{{ $h->comment }}</td><td class="num">{{ fin_amount($h->amount) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $history->links() }}</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'matrix')
        <x-fin.card title="Approval matrix" subtitle="Which permission approves which document, by amount. The most specific rule wins; with no rule, finance.approve is required." flush>
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Document</th><th class="num">From</th><th class="num">Up to</th><th>Approved by</th><th>Notes</th><th>Status</th>@if (fin_can('finance.settings.manage'))<th></th>@endif</tr></thead>
                    <tbody>
                    @foreach ($rules as $r)
                        <tr>
                            <td>{{ $r->document_type === '*' ? 'All documents' : (config('finance.documents.'.$r->document_type) ?? $r->document_type) }}</td>
                            <td class="num">{{ fin_amount($r->min_amount) }}</td><td class="num">{{ $r->max_amount !== null ? fin_amount($r->max_amount) : 'No limit' }}</td>
                            <td>{{ $r->approver_permission === 'auto' ? 'Automatic (no approver)' : $r->approver_permission }}</td>
                            <td class="max-w-xs truncate text-xs text-gray-500">{{ $r->notes }}</td>
                            <td><x-fin.badge :status="$r->is_active ? 'active' : 'inactive'" /></td>
                            @if (fin_can('finance.settings.manage'))
                                <td class="text-right"><button type="button" class="fin-link text-xs" x-data x-on:click="$dispatch('open-modal', 'rule-{{ $r->id }}')">Edit</button>
                                    <x-fin.modal name="rule-{{ $r->id }}" title="Edit approval rule">@include('finance.approvals.rule-form', ['rule' => $r])</x-fin.modal></td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (fin_can('finance.settings.manage'))
                <div class="border-t border-gray-100 p-5"><p class="mb-3 text-sm font-semibold">Add rule</p>@include('finance.approvals.rule-form', ['rule' => null])</div>
            @endif
        </x-fin.card>
    @elseif ($tab === 'limits')
        <x-fin.card title="Spending limits" subtitle="The most one person may approve. Above the limit, someone with a higher limit must approve." flush>
            @if ($limits->isEmpty())
                <x-fin.empty title="No personal limits set" icon="scale">Without a limit, an approver can approve any amount their permission allows.</x-fin.empty>
            @else
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Approver</th><th>Document</th><th class="num">Maximum</th>@if (fin_can('finance.settings.manage'))<th></th>@endif</tr></thead>
                        <tbody>
                        @foreach ($limits as $l)
                            <tr><td>{{ $l->user?->name }}</td><td>{{ $l->document_type === '*' ? 'All documents' : config('finance.documents.'.$l->document_type) }}</td><td class="num">{{ fin_amount($l->max_amount) }}</td>
                                @if (fin_can('finance.settings.manage'))<td class="text-right"><form method="POST" action="{{ route('fin.approvals.limits.destroy', $l) }}" data-confirm="Remove this limit?">@csrf @method('DELETE')<button class="text-xs font-medium text-red-600 hover:text-red-800">Remove</button></form></td>@endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if (fin_can('finance.settings.manage'))
                <form method="POST" action="{{ route('fin.approvals.limits.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">
                    @csrf
                    <x-fin.field label="Approver" name="user_id" required :options="$financeUsers->pluck('name', 'id')->all()" />
                    <x-fin.field label="Document" name="document_type" required :options="['*' => 'All documents'] + config('finance.documents')" />
                    <x-fin.field label="Maximum amount" name="max_amount" type="number" min="0" required />
                    <x-fin.btn variant="secondary">Save limit</x-fin.btn>
                </form>
            @endif
        </x-fin.card>
    @elseif ($tab === 'sod')
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-fin.card title="Rules enforced by the system">
                <ul class="space-y-3 text-sm text-gray-700">
                    @foreach ([
                        'The person who prepares a document can never approve it (checked against preparer, requester, claimant and HR submitter).',
                        'Receipts and tax schedules must be verified by someone other than the preparer.',
                        'Supplier bank or mobile money details only change after a second person approves.',
                        'Approved payment batches are released (posted) by someone with posting rights; bank transfers happen outside the system.',
                        'HR can submit payroll but cannot release payroll payments.',
                        'Posted entries are never edited or deleted; corrections are reversals with a reason.',
                        'Closed periods reject postings; reopening is logged as an exception.',
                        'Bank account numbers are encrypted at rest and masked on screen.',
                    ] as $rule)
                        <li class="flex gap-2"><x-fin.icon name="tick" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />{{ $rule }}</li>
                    @endforeach
                </ul>
            </x-fin.card>
            <x-fin.card title="Who can do what" flush>
                <div class="fin-scroll">
                    <table class="fin-table">
                        <thead><tr><th>Permission</th>@foreach (config('finance.roles') as $r)<th class="text-center">{{ $r['label'] }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach (config('finance.permissions') as $key => $label)
                            <tr><td class="whitespace-normal text-xs">{{ $label }}</td>@foreach (config('finance.roles') as $r)<td class="text-center">@if (in_array($key, $r['permissions']))<x-fin.icon name="tick" class="mx-auto h-4 w-4 text-emerald-600" />@else<span class="text-gray-300">—</span>@endif</td>@endforeach</tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-fin.card>
        </div>
    @else
        <x-fin.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4">
                <input type="hidden" name="tab" value="exceptions">
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="open" @selected(request('status', 'open') === 'open')>Open</option><option value="resolved" @selected(request('status') === 'resolved')>Resolved</option><option value="all" @selected(request('status') === 'all')>All</option></select>
                <x-fin.btn variant="secondary" icon="filter">Filter</x-fin.btn>
            </form>
            @if ($exceptions->isEmpty())
                <x-fin.empty title="No exceptions" icon="shield">Blocked self-approvals, limit breaches, closed-period postings, overdue approvals and reopened periods are listed here for escalation.</x-fin.empty>
            @else
                <div class="divide-y divide-gray-100">
                    @foreach ($exceptions as $e)
                        <div class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center">
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2 text-sm font-medium text-gray-900"><x-fin.badge :status="$e->severity === 'high' ? 'high' : 'pending'" :label="ucfirst($e->severity)" /> {{ str_replace('_', ' ', $e->type) }}</p>
                                <p class="mt-1 text-sm text-gray-700">{{ $e->message }}</p>
                                <p class="text-xs text-gray-500">{{ $e->created_at->format('d M Y H:i') }} · {{ $e->user?->name ?? 'System' }}@if ($e->resolution) · Resolved by {{ $e->resolver?->name }}: {{ $e->resolution }}@endif</p>
                            </div>
                            @if ($e->status === 'open' && fin_can('finance.settings.manage'))
                                <form method="POST" action="{{ route('fin.approvals.exceptions.resolve', $e) }}" class="flex gap-2">@csrf<input name="resolution" required placeholder="How was it handled?" class="rounded-lg border-gray-300 text-xs"><x-fin.btn size="sm" variant="secondary">Resolve</x-fin.btn></form>
                            @else
                                <x-fin.badge :status="$e->status" />
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $exceptions->links() }}</div>
            @endif
        </x-fin.card>
    @endif
</x-fin.layout>
