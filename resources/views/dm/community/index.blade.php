<x-dm.layout title="Audience inbox" module="community">
    <x-dm.page-head no="08" title="Audience & community" subtitle="Comments, messages and mentions in one queue with priority and response time.">
        <x-dm.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'log')">Log message</x-dm.btn>
    </x-dm.page-head>
    <div class="mb-5 flex items-start gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700"><x-dm.icon name="chat" class="mt-0.5 h-4 w-4 text-gray-500" /><span>Platform inboxes are not connected (only where APIs and consent allow). Log important comments and messages here; replies are recorded here and posted on the platform by hand.</span></div>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-dm.kpi label="Open" :value="$stats['open']" /><x-dm.kpi label="Past response time" :value="$stats['overdue']" :tone="$stats['overdue'] ? 'bad' : 'default'" />
        <x-dm.kpi label="Negative, unresolved" :value="$stats['negative']" :tone="$stats['negative'] ? 'warn' : 'default'" /><x-dm.kpi label="Avg first response" :value="$stats['avgResponse'] ? $stats['avgResponse'].' h' : '—'" />
    </div>
    <div class="mt-6"><x-dm.tabs :active="$tab" :tabs="['open' => 'Response queue', 'mine' => 'Assigned to me', 'escalated' => 'Escalated', 'resolved' => 'Resolved']" /></div>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        <x-dm.card flush class="lg:col-span-2">
            <form method="GET" class="flex gap-2 border-b border-gray-100 p-3"><input type="hidden" name="tab" value="{{ $tab }}">
                <select name="kind" onchange="this.form.submit()" class="flex-1 rounded-lg border-gray-300 py-1.5 text-xs" aria-label="Type"><option value="">All types</option>@foreach (['comment' => 'Comments', 'message' => 'Messages', 'mention' => 'Mentions'] as $k => $l)<option value="{{ $k }}" @selected(request('kind') === $k)>{{ $l }}</option>@endforeach</select>
                <select name="sentiment" onchange="this.form.submit()" class="flex-1 rounded-lg border-gray-300 py-1.5 text-xs" aria-label="Sentiment"><option value="">Any sentiment</option>@foreach (['positive', 'neutral', 'negative'] as $s)<option value="{{ $s }}" @selected(request('sentiment') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
            </form>
            @forelse ($list as $c)
                <a href="{{ request()->fullUrlWithQuery(['open' => $c->id]) }}" class="block border-b border-gray-100 px-4 py-3 last:border-0 {{ $open && $open->id === $c->id ? 'bg-indigo-50' : 'hover:bg-gray-50' }}">
                    <span class="flex items-center justify-between gap-2"><span class="truncate text-sm font-medium">{{ $c->author }}</span><span class="shrink-0 text-[11px] {{ $c->status !== 'resolved' && $c->sla_due_at?->isPast() ? 'font-semibold text-red-700' : 'text-gray-500' }}">{{ $c->status !== 'resolved' && $c->sla_due_at ? ($c->sla_due_at->isPast() ? 'overdue' : 'due '.$c->sla_due_at->diffForHumans(null, true)) : $c->received_at->format('d M') }}</span></span>
                    <span class="block truncate text-xs text-gray-600">{{ $c->body }}</span>
                    <span class="mt-1 flex flex-wrap gap-1"><x-dm.badge :status="$c->priority" :label="$c->priority" /><x-dm.badge :status="$c->sentiment" :label="$c->sentiment" /><span class="text-[11px] text-gray-500">{{ $c->channel ? dm_platform($c->channel->platform) : '' }} · {{ $c->kind }}</span></span>
                </a>
            @empty
                <x-dm.empty title="Queue is clear" icon="chat" />
            @endforelse
            @if ($list->hasPages())<div class="border-t border-gray-100 px-4 py-3">{{ $list->links() }}</div>@endif
        </x-dm.card>
        <div class="lg:col-span-3">
            @if ($open)
                <x-dm.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div><p class="text-xs font-semibold text-gray-500">{{ $open->code }} · {{ $open->channel?->name ?? 'No channel' }} · {{ $open->kind }} · {{ $open->received_at->format('d M Y H:i') }}</p><p class="text-base font-semibold">{{ $open->author }}</p></div>
                        <x-dm.badge :status="$open->status" :label="$open->status" />
                    </div>
                    <p class="mt-3 whitespace-pre-line rounded-lg bg-gray-50 p-3 text-sm">{{ $open->body }}</p>
                    <p class="mt-2 text-xs text-gray-500">Assigned: {{ $open->assignee?->name ?? 'nobody' }} · tags: {{ collect($open->tags)->join(', ') ?: '—' }}{{ $open->responded_at ? ' · first reply '.$open->responded_at->diffForHumans() : '' }}</p>
                    <div class="mt-4 space-y-2">
                        @foreach ($open->replies as $r)
                            <div class="rounded-lg {{ $r->kind === 'note' ? 'border border-dashed border-gray-300 bg-white' : 'bg-indigo-50' }} p-3 text-sm"><p class="text-xs text-gray-500">{{ $r->kind === 'note' ? 'Internal note' : 'Reply' }} · {{ $r->user?->name }} · {{ $r->created_at?->format('d M H:i') }}</p><p class="mt-1 whitespace-pre-line">{{ $r->body }}</p></div>
                        @endforeach
                    </div>
                    @if ($open->status !== 'resolved')
                        <form method="POST" action="{{ route('dm.community.reply', $open) }}" class="mt-4 space-y-2">@csrf
                            <textarea name="body" rows="3" required placeholder="Write the reply you posted (or will post) on the platform" class="block w-full rounded-lg border-gray-300 text-sm" aria-label="Reply"></textarea>
                            <div class="flex items-center justify-between"><label class="flex items-center gap-2 text-xs text-gray-600"><input type="checkbox" name="internal" value="1" class="rounded border-gray-300"> Internal note only</label><x-dm.btn size="sm" icon="send">Save reply</x-dm.btn></div>
                        </form>
                    @endif
                    <div class="mt-4 grid grid-cols-1 gap-3 border-t border-gray-100 pt-4 sm:grid-cols-2">
                        <form method="POST" action="{{ route('dm.community.assign', $open) }}" class="flex gap-2">@csrf<select name="user_id" class="flex-1 rounded-lg border-gray-300 text-xs" aria-label="Assign to"><option value="">Unassigned</option>@foreach ($team as $id => $n)<option value="{{ $id }}" @selected($open->assigned_to == $id)>{{ $n }}</option>@endforeach</select><x-dm.btn size="sm" variant="secondary">Assign</x-dm.btn></form>
                        <form method="POST" action="{{ route('dm.community.tag', $open) }}" class="flex gap-2">@csrf<input name="tags" value="{{ collect($open->tags)->join(', ') }}" placeholder="fees, enrolment" class="flex-1 rounded-lg border-gray-300 text-xs" aria-label="Tags">
                            <select name="sentiment" class="rounded-lg border-gray-300 text-xs" aria-label="Sentiment">@foreach (['positive', 'neutral', 'negative'] as $s)<option value="{{ $s }}" @selected($open->sentiment === $s)>{{ ucfirst($s) }}</option>@endforeach</select><x-dm.btn size="sm" variant="secondary">Tag</x-dm.btn></form>
                        @if ($open->status !== 'escalated' && $open->status !== 'resolved')<form method="POST" action="{{ route('dm.community.escalate', $open) }}" class="flex gap-2">@csrf<input name="reason" required placeholder="Why escalate" class="flex-1 rounded-lg border-gray-300 text-xs" aria-label="Escalation reason"><x-dm.btn size="sm" variant="secondary">Escalate</x-dm.btn></form>@endif
                        <form method="POST" action="{{ route('dm.community.resolve', $open) }}">@csrf @if ($open->status === 'resolved')<input type="hidden" name="reopen" value="1"><x-dm.btn size="sm" variant="secondary">Reopen</x-dm.btn>@else<x-dm.btn size="sm" variant="success" icon="tick">Mark resolved</x-dm.btn>@endif</form>
                    </div>
                </x-dm.card>
            @else
                <x-dm.card><x-dm.empty title="Select a conversation" icon="chat" /></x-dm.card>
            @endif
        </div>
    </div>
    <x-dm.modal name="log" title="Log comment or message">
        <form method="POST" action="{{ route('dm.community.store') }}" class="space-y-4">@csrf
            <div class="grid grid-cols-2 gap-3"><x-dm.field label="Channel" name="channel_id" :options="$channels" blank="—" /><x-dm.field label="Type" name="kind" :options="['comment' => 'Comment', 'message' => 'Direct message', 'mention' => 'Mention']" /></div>
            <div class="grid grid-cols-2 gap-3"><x-dm.field label="From (name or handle)" name="author" required /><x-dm.field label="Received" name="received_at" type="datetime-local" :value="now()->format('Y-m-d\TH:i')" /></div>
            <x-dm.field label="Message" name="body" type="textarea" required />
            <div class="grid grid-cols-3 gap-3"><x-dm.field label="Sentiment" name="sentiment" :options="['neutral' => 'Neutral', 'positive' => 'Positive', 'negative' => 'Negative']" /><x-dm.field label="Priority" name="priority" :options="['normal' => 'Normal', 'high' => 'High (4 h)', 'low' => 'Low (48 h)']" /><x-dm.field label="Tags" name="tags" placeholder="fees, course" /></div>
            <div class="flex justify-end"><x-dm.btn>Add to inbox</x-dm.btn></div></form>
    </x-dm.modal>
</x-dm.layout>
