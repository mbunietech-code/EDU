<x-hr.layout title="Performance" module="performance">
    <x-hr.page-head no="13" title="Performance management" subtitle="Goals, KPIs, feedback and review cycles. Staff see only their own reviews; managers their team.">
        @if (hr_can('hr.performance.manage'))<x-hr.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'cycle')">Review cycle</x-hr.btn>@endif
        <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'goal')">New goal</x-hr.btn>
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-hr.kpi label="Reviews due" :value="$stats['due']" hint="Next 14 days" :tone="$stats['due'] ? 'warn' : 'default'" />
        <x-hr.kpi label="Goals on track" :value="$stats['onTrack'].'%'" :hint="$goals->count().' goals in your scope'" />
        <x-hr.kpi label="Feedback pending" :value="$stats['feedback']" hint="Asked of you" />
    </div>
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['goals' => 'Goals & KPIs', 'cycles' => 'Review cycles', 'reviews' => 'Appraisals', 'feedback' => 'Feedback']" /></div>
    @if ($tab === 'goals')
        <x-hr.card flush>
            @forelse ($goals as $g)
                <div class="flex flex-col gap-2 border-b border-gray-100 px-5 py-4 last:border-0 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ $g->title }}</p><p class="text-xs text-gray-500">{{ $g->staff?->fullName() }} · {{ $g->kpi }} · weight {{ $g->weight }}% · due {{ hr_date($g->due_on) }}</p>
                        <div class="mt-2 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $g->status === 'off_track' ? 'bg-red-500' : ($g->status === 'at_risk' ? 'bg-amber-500' : 'bg-indigo-500') }}" style="width: {{ $g->progress }}%"></div></div></div>
                    <form method="POST" action="{{ route('hr.performance.goals.update', $g) }}" class="flex items-center gap-2">@csrf
                        <input type="number" name="progress" min="0" max="100" value="{{ $g->progress }}" class="w-20 rounded-lg border-gray-300 text-xs" aria-label="Progress %">
                        <select name="status" class="rounded-lg border-gray-300 text-xs" aria-label="Status">@foreach (['on_track' => 'On track', 'at_risk' => 'At risk', 'off_track' => 'Off track', 'done' => 'Done'] as $k => $v)<option value="{{ $k }}" @selected($g->status === $k)>{{ $v }}</option>@endforeach</select>
                        <x-hr.btn size="sm" variant="secondary">Save</x-hr.btn></form>
                </div>
            @empty
                <x-hr.empty title="No goals yet" icon="chart" />
            @endforelse
        </x-hr.card>
    @elseif ($tab === 'cycles')
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Cycle</th><th>Period</th><th>Reviews due</th><th>Progress</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse ($cycles as $c)<tr><td>{{ $c->name }}</td><td>{{ hr_date($c->starts_on) }} – {{ hr_date($c->ends_on) }}</td><td>{{ hr_date($c->review_due_on) }}</td><td>{{ $c->done_count }}/{{ $c->reviews_count }} completed</td><td><x-hr.badge :status="$c->status === 'open' ? 'active' : 'closed'" :label="$c->status" /></td>
                <td>@if ($c->status === 'open' && hr_can('hr.performance.manage'))<form method="POST" action="{{ route('hr.performance.cycles.close', $c) }}" data-confirm="Close this cycle?">@csrf<x-hr.btn size="sm" variant="secondary">Close cycle</x-hr.btn></form>@endif</td></tr>@empty<tr><td colspan="6" class="text-gray-500">No review cycles.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @elseif ($tab === 'reviews')
        <x-hr.card flush>
            @forelse ($reviews as $r)
                @php $isSelf = (int) auth()->user()->person?->id === (int) $r->staff_id; @endphp
                <div class="border-b border-gray-100 px-5 py-4 last:border-0" x-data="{ open: false }">
                    <div class="flex items-center justify-between gap-3"><div><p class="text-sm font-medium">{{ $r->staff?->fullName() }} · {{ $r->cycle?->name }}</p><p class="text-xs text-gray-500">Reviewer {{ $r->reviewer?->name ?? 'HR' }} · self {{ $r->self_score ?? '–' }}/5 · manager {{ $r->manager_score ?? '–' }}/5</p></div>
                        <div class="flex items-center gap-2"><x-hr.badge :status="$r->status === 'completed' ? 'approved' : 'pending'" :label="str_replace('_', ' ', $r->status)" />@if ($r->status !== 'completed')<button type="button" @click="open = !open" class="fin-link text-xs">{{ $isSelf ? 'Self-review' : 'Review' }}</button>@endif</div></div>
                    @if ($r->status !== 'completed')
                        <form x-show="open" x-cloak method="POST" action="{{ route('hr.performance.reviews.update', $r) }}" class="mt-3 grid grid-cols-1 gap-3 rounded-lg bg-gray-50 p-3 sm:grid-cols-4">@csrf
                            @if ($isSelf)
                                <x-hr.field label="Self score (1-5)" name="self_score" type="number" step="1" min="1" max="5" :value="$r->self_score" /><x-hr.field label="Self comment" name="self_comment" :value="$r->self_comment" class="sm:col-span-3" />
                            @else
                                <x-hr.field label="Manager score (1-5)" name="manager_score" type="number" step="1" min="1" max="5" :value="$r->manager_score" /><x-hr.field label="Manager comment" name="manager_comment" :value="$r->manager_comment" class="sm:col-span-2" />
                                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="complete" value="1" class="rounded border-gray-300 text-indigo-600"> Complete review</label>
                            @endif
                            <div class="sm:col-span-4"><x-hr.btn size="sm">Save</x-hr.btn></div></form>
                    @endif
                </div>
            @empty
                <x-hr.empty title="No reviews in your scope" icon="chart" />
            @endforelse
        </x-hr.card>
    @else
        <x-hr.card flush>
            <form method="POST" action="{{ route('hr.performance.feedback.store') }}" class="grid grid-cols-1 gap-3 border-b border-gray-100 p-5 sm:grid-cols-3 sm:items-end">@csrf
                <x-hr.field label="Feedback about" name="about_staff_id" required :options="$peopleOptions" blank="Choose…" /><x-hr.field label="Ask" name="from_user_id" required :options="$users" blank="Choose…" /><x-hr.btn variant="secondary">Request feedback</x-hr.btn></form>
            @forelse ($feedback as $f)
                <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0"><p><strong>{{ $f->about?->fullName() }}</strong> · asked of {{ $f->fromUser?->name }} by {{ $f->requester?->name }} <x-hr.badge :status="$f->status === 'given' ? 'approved' : 'pending'" :label="$f->status" /></p>
                    @if ($f->body)<p class="mt-1 text-gray-700">{{ $f->body }}</p>@elseif ((int) $f->from_user_id === (int) auth()->id())
                        <form method="POST" action="{{ route('hr.performance.feedback.give', $f) }}" class="mt-2 flex gap-2">@csrf<input name="body" required placeholder="Your feedback" class="flex-1 rounded-lg border-gray-300 text-xs"><x-hr.btn size="sm">Send</x-hr.btn></form>@endif</div>
            @empty
                <x-hr.empty title="No feedback yet" icon="chat" />
            @endforelse
        </x-hr.card>
    @endif
    <x-hr.modal name="goal" title="Set goal">
        <form method="POST" action="{{ route('hr.performance.goals.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Person" name="staff_id" required :options="$peopleOptions" /><x-hr.field label="Goal" name="title" required /><x-hr.field label="KPI / measure" name="kpi" />
            <div class="grid grid-cols-3 gap-3"><x-hr.field label="Cycle" name="cycle_id" :options="$cycleOptions" blank="—" /><x-hr.field label="Weight %" name="weight" type="number" step="1" min="0" max="100" /><x-hr.field label="Due" name="due_on" type="date" /></div>
            <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
    </x-hr.modal>
    <x-hr.modal name="cycle" title="Start review cycle">
        <form method="POST" action="{{ route('hr.performance.cycles.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Name" name="name" required placeholder="H2 2026 appraisals" />
            <div class="grid grid-cols-3 gap-3"><x-hr.field label="Starts" name="starts_on" type="date" required /><x-hr.field label="Ends" name="ends_on" type="date" required /><x-hr.field label="Reviews due" name="review_due_on" type="date" required /></div>
            <p class="text-xs text-gray-500">A review is created for every active employee, contractor and intern, assigned to their line manager.</p>
            <div class="flex justify-end"><x-hr.btn>Start</x-hr.btn></div></form>
    </x-hr.modal>
</x-hr.layout>
