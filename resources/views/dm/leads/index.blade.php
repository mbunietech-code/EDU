<x-dm.layout title="Leads" module="leads">
    <x-dm.page-head no="09" title="Leads & inquiries" subtitle="From first message to enrolment. Consent is recorded for every lead; personal data has a retention date.">
        @if (dm_can('digital.leads.export'))<x-dm.btn variant="secondary" icon="download" :href="route('dm.leads.export')" data-confirm="Export leads with personal data? The export is logged.">Export</x-dm.btn>@endif
        <x-dm.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'lead')">Add lead</x-dm.btn>
    </x-dm.page-head>
    @php $stages = config('digital.lead_stages'); @endphp
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-dm.kpi label="Open leads" :value="$leads->whereNotIn('stage', ['won', 'lost'])->count()" />
        <x-dm.kpi label="Follow-ups due" :value="$due" :tone="$due ? 'warn' : 'default'" :href="route('dm.leads.index', ['view' => 'table', 'mine' => 1])" />
        <x-dm.kpi label="Conversion rate" :value="$conversion !== null ? $conversion.'%' : '—'" hint="Converted / all leads" />
        <x-dm.kpi label="Past retention" :value="$expired" :tone="$expired ? 'warn' : 'default'" hint="Anonymise these" />
    </div>
    <div class="mt-6 flex flex-wrap items-center gap-2">
        <div class="inline-flex rounded-lg border border-gray-300 bg-white p-0.5 text-sm">@foreach (['board' => 'Pipeline', 'table' => 'Table', 'sources' => 'Sources'] as $k => $l)<a href="{{ request()->fullUrlWithQuery(['view' => $k]) }}" class="rounded-md px-3 py-1 {{ $view === $k ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $l }}</a>@endforeach</div>
        <form method="GET" class="ml-auto flex flex-wrap gap-2"><input type="hidden" name="view" value="{{ $view }}">
            <input name="q" value="{{ request('q') }}" placeholder="Name, phone, interest" class="rounded-lg border-gray-300 py-1.5 text-sm" aria-label="Search leads">
            <select name="campaign" class="rounded-lg border-gray-300 py-1.5 text-sm" aria-label="Campaign"><option value="">All campaigns</option>@foreach ($campaigns as $id => $n)<option value="{{ $id }}" @selected(request('campaign') == $id)>{{ $n }}</option>@endforeach</select>
            <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="mine" value="1" @checked(request('mine')) class="rounded border-gray-300"> Mine</label>
            <x-dm.btn variant="secondary" size="sm">Filter</x-dm.btn></form>
    </div>
    <div class="mt-4">
    @if ($view === 'board')
        <div class="fin-scroll" x-data="{ drag: null, async move(stage) { if (!this.drag) return; const f = new FormData(); f.append('_token', document.querySelector('meta[name=csrf-token]').content); f.append('stage', stage); if (stage === 'lost') { const n = prompt('Why was this lead lost?'); if (!n) { this.drag = null; return } f.append('note', n) }
                const r = await fetch(this.drag, { method: 'POST', body: f, headers: { 'Accept': 'application/json' } }); if (r.ok) { location.reload() } else { const j = await r.json().catch(() => ({})); alert(j.message || 'Could not move the lead.') } this.drag = null } }">
            <div class="grid min-w-[1080px] grid-cols-6 gap-3">
                @foreach ($stages as $k => $l)
                    @php $col = $leads->where('stage', $k); @endphp
                    <div class="rounded-xl bg-gray-100 p-2" @dragover.prevent @drop.prevent="move('{{ $k }}')">
                        <p class="flex items-center justify-between px-1 pb-2 text-xs font-semibold uppercase tracking-wider text-gray-600">{{ $l }} <span class="rounded-full bg-white px-2 text-[11px]">{{ $col->count() }}</span></p>
                        <div class="space-y-2">
                            @foreach ($col as $lead)
                                <a href="{{ route('dm.leads.show', $lead) }}" draggable="true" @dragstart="drag = '{{ route('dm.leads.stage', $lead) }}'" class="block cursor-move rounded-lg border border-gray-200 bg-white p-2.5 hover:border-indigo-300">
                                    <span class="block truncate text-sm font-medium">{{ $lead->name }}</span>
                                    <span class="block truncate text-xs text-gray-500">{{ $lead->interest ?? '—' }}</span>
                                    <span class="mt-1 flex items-center justify-between text-[11px] text-gray-500"><span>{{ $lead->source_label ?? '—' }}</span>@if ($lead->next_follow_up_on)<span class="{{ $lead->next_follow_up_on->lte(today()) && ! in_array($lead->stage, ['won', 'lost']) ? 'font-semibold text-red-700' : '' }}">{{ $lead->next_follow_up_on->format('d M') }}</span>@endif</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-gray-500">Drag a card to another column to change its stage.</p>
        </div>
    @elseif ($view === 'table')
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Lead</th><th>Contact</th><th>Source</th><th>Interest</th><th>Stage</th><th>Owner</th><th>Follow up</th></tr></thead><tbody>
            @forelse ($leads as $l)<tr><td><a class="fin-link" href="{{ route('dm.leads.show', $l) }}">{{ $l->name }}</a><p class="text-xs text-gray-500">{{ $l->code }}</p></td><td>{{ $l->phone ?? $l->email }}</td><td>{{ $l->source_label ?? '—' }}<p class="text-xs text-gray-500">{{ $l->campaign?->name }}</p></td><td>{{ $l->interest ?? '—' }}</td>
                <td><x-dm.badge :status="$l->stage" :label="$stages[$l->stage]" /></td><td>{{ $l->assignee?->name ?? '—' }}</td><td class="{{ $l->next_follow_up_on && $l->next_follow_up_on->lte(today()) && ! in_array($l->stage, ['won', 'lost']) ? 'font-medium text-red-700' : '' }}">{{ dm_date($l->next_follow_up_on) }}</td></tr>
            @empty<tr><td colspan="7" class="text-gray-500">No leads.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-dm.card title="Leads by source"><x-dm.chart type="doughnut" :money="false" height="h-64" :labels="$bySource->keys()->all()" :datasets="[['label' => 'Leads', 'data' => $bySource->values()->all()]]" /></x-dm.card>
            <x-dm.card title="Source attribution" subtitle="Where the first contact came from (recorded, not tracked)" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Source</th><th class="num">Leads</th><th class="num">Share</th></tr></thead><tbody>
                @php $total = max(1, $bySource->sum()); @endphp
                @forelse ($bySource as $s => $n)<tr><td>{{ $s }}</td><td class="num">{{ $n }}</td><td class="num">{{ round($n / $total * 100) }}%</td></tr>@empty<tr><td colspan="3" class="text-gray-500">No leads yet.</td></tr>@endforelse
            </tbody></table></div></x-dm.card>
        </div>
    @endif
    </div>
    <x-dm.modal name="lead" title="Add lead" width="max-w-2xl" :show="request('new') == 1">
        <form method="POST" action="{{ route('dm.leads.store') }}" class="space-y-4">@csrf
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Name" name="name" required /><x-dm.field label="Phone" name="phone" placeholder="+255…" /><x-dm.field label="Email" name="email" type="email" /></div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Source" name="source_label" :options="['Instagram' => 'Instagram', 'Facebook' => 'Facebook', 'TikTok' => 'TikTok', 'WhatsApp' => 'WhatsApp', 'Website' => 'Website', 'Referral' => 'Referral', 'Event' => 'Event', 'Other' => 'Other']" blank="—" />
                <x-dm.field label="Channel" name="channel_id" :options="$channels" blank="—" /><x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" /></div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Interested in" name="interest" placeholder="Course or product" /><x-dm.field label="Expected value (TZS)" name="value" type="number" min="0" /><x-dm.field label="Owner" name="assigned_to" :options="$team" blank="Me" /></div>
            <x-dm.field label="Next follow-up" name="next_follow_up_on" type="date" />
            <x-dm.field label="Notes" name="notes" type="textarea" />
            <div class="rounded-lg border border-amber-200 bg-amber-50 p-3">
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="consent" value="1" required class="mt-0.5 rounded border-gray-300 text-indigo-600"><span>The person agreed to be contacted by MbunieHub about this inquiry.</span></label>
                <input name="consent_source" placeholder="How consent was given (e.g. WhatsApp message 24 Nov)" class="mt-2 block w-full rounded-lg border-gray-300 text-xs" aria-label="Consent source">
            </div>
            <div class="flex justify-end"><x-dm.btn>Save lead</x-dm.btn></div></form>
    </x-dm.modal>
</x-dm.layout>
