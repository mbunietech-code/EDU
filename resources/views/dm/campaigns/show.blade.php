@php use App\Digital\Services\CampaignService; $canEdit = $c->status !== 'closed' && (dm_can('digital.campaigns.manage') || (dm_can('digital.campaigns.draft') && (int) $c->owner_user_id === (int) auth()->id())); @endphp
<x-dm.layout :title="$c->name" module="campaigns" :crumbs="[$c->code => null]">
    <x-dm.page-head :title="$c->name" :subtitle="$c->code.' · '.(CampaignService::OBJECTIVES[$c->objective] ?? $c->objective).' · '.dm_date($c->starts_on).' – '.dm_date($c->ends_on).' · owner '.($c->owner?->name ?? '—')">
        <x-dm.badge :status="$c->status" :label="str_replace('_', ' ', $c->status)" />
        @if (dm_can('digital.campaigns.draft') && in_array($c->status, ['draft', 'paused']))<form method="POST" action="{{ route('dm.campaigns.activate', $c) }}">@csrf<x-dm.btn icon="check">{{ dm_can('digital.campaigns.manage') ? 'Activate' : 'Send for approval' }}</x-dm.btn></form>@endif
        @if (dm_can('digital.campaigns.manage') && $c->status === 'active')<form method="POST" action="{{ route('dm.campaigns.status', $c) }}">@csrf<input type="hidden" name="action" value="pause"><x-dm.btn variant="secondary">Pause</x-dm.btn></form>@endif
        @if (dm_can('digital.campaigns.manage') && ! in_array($c->status, ['closed', 'in_review']))<form method="POST" action="{{ route('dm.campaigns.status', $c) }}" data-confirm="Close this campaign? It can no longer be edited.">@csrf<input type="hidden" name="action" value="close"><x-dm.btn variant="secondary">Close</x-dm.btn></form>@endif
        @if (dm_can('digital.campaigns.draft'))<form method="POST" action="{{ route('dm.campaigns.duplicate', $c) }}">@csrf<x-dm.btn variant="secondary">Duplicate</x-dm.btn></form>@endif
    </x-dm.page-head>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-6">
        <x-dm.kpi label="Reach" :value="dm_num($r['reach'])" /><x-dm.kpi label="Engagements" :value="dm_num($r['engagements'])" /><x-dm.kpi label="Clicks" :value="dm_num($r['clicks'])" />
        <x-dm.kpi label="Leads" :value="$r['leads']" :hint="$r['won'].' converted'" /><x-dm.kpi label="Spend" :value="dm_money($r['spend'])" :hint="'of '.dm_money($c->budget_planned).' planned'" :tone="(float) $c->budget_planned > 0 && $r['spend'] > (float) $c->budget_planned ? 'bad' : 'default'" />
        <x-dm.kpi label="Est. ROI" :value="$r['roi'] !== null ? $r['roi'].'%' : '—'" :hint="$r['cpl'] ? 'Cost per lead '.dm_money($r['cpl']) : 'Estimate'" />
    </div>
    @if ($r['progress'] !== null)<div class="mt-4 rounded-xl border border-gray-200 bg-white p-4"><div class="flex justify-between text-sm"><span>Target: {{ number_format((float) $c->target_value) }} {{ strtolower(CampaignService::KPIS[$c->target_kpi] ?? '') }}</span><span class="font-semibold">{{ $r['progress'] }}%</span></div><div class="mt-2 h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full bg-indigo-500" style="width: {{ $r['progress'] }}%"></div></div></div>@endif
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-dm.card title="Creatives (posts)" flush>
                <x-slot:actions>@if (dm_can('digital.content.create') && $c->status !== 'closed')<x-dm.btn size="sm" variant="secondary" icon="plus" :href="route('dm.posts.create', ['campaign' => $c->id])">Post</x-dm.btn>@endif</x-slot:actions>
                <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Post</th><th>When</th><th>Status</th></tr></thead><tbody>
                    @forelse ($c->posts->sortByDesc('id') as $p)<tr><td>@if (dm_can('digital.content.create'))<a class="fin-link" href="{{ route('dm.posts.show', $p) }}">{{ $p->title }}</a>@else{{ $p->title }}@endif</td><td>{{ $p->scheduled_at?->format('d M H:i') ?? '—' }}</td><td><x-dm.badge :status="$p->status" :label="config('digital.post_statuses.'.$p->status)" /></td></tr>
                    @empty<tr><td colspan="3" class="text-gray-500">No posts yet.</td></tr>@endforelse
                </tbody></table></div>
            </x-dm.card>
            <x-dm.card title="Budget lines and spend" flush>
                <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Month</th><th>Channel</th><th class="num">Planned</th></tr></thead><tbody>
                    @forelse ($c->budgetLines->sortBy('month') as $l)<tr><td>{{ $l->month->format('M Y') }}</td><td>{{ $l->channel?->name ?? 'All channels' }}</td><td class="num">{{ dm_money($l->planned) }}</td></tr>
                    @empty<tr><td colspan="3" class="text-gray-500">No budget lines. Plan them on Ads Budgets & Spend.</td></tr>@endforelse
                </tbody></table></div>
                <div class="border-t border-gray-100 px-5 py-3 text-sm">Spend: {{ $c->spend->count() }} entries · approved {{ dm_money($c->spend->whereIn('status', ['approved', 'reconciled'])->sum('amount')) }} · budget requests: {{ $c->budgetRequests->count() }}
                    @if (dm_can('digital.spend') || dm_can('digital.budget'))<a href="{{ route('dm.budgets.index', ['tab' => 'spend', 'campaign' => $c->id]) }}" class="fin-link ml-2">Open</a>@endif</div>
            </x-dm.card>
            @if ($canEdit)
                <x-dm.card title="Edit campaign">
                    <form method="POST" action="{{ route('dm.campaigns.update', $c) }}" class="space-y-4">@csrf @method('PUT')
                        <x-dm.field label="Name" name="name" required :value="$c->name" />
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Objective" name="objective" required :options="CampaignService::OBJECTIVES" :value="$c->objective" /><x-dm.field label="Starts" name="starts_on" type="date" :value="$c->starts_on?->toDateString()" /><x-dm.field label="Ends" name="ends_on" type="date" :value="$c->ends_on?->toDateString()" /></div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Planned budget" name="budget_planned" type="number" min="0" :value="$c->budget_planned" /><x-dm.field label="Target KPI" name="target_kpi" :options="CampaignService::KPIS" blank="—" :value="$c->target_kpi" /><x-dm.field label="Target value" name="target_value" type="number" min="0" :value="$c->target_value" /></div>
                        <div><span class="mb-1 block text-sm font-medium text-gray-700">Channels</span><div class="flex flex-wrap gap-3">@foreach ($channelOptions as $id => $n)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="channel_ids[]" value="{{ $id }}" @checked(in_array($id, $c->channel_ids ?? [])) class="rounded border-gray-300 text-indigo-600">{{ $n }}</label>@endforeach</div></div>
                        <div><span class="mb-1 block text-sm font-medium text-gray-700">Team</span><div class="flex flex-wrap gap-3">@foreach ($team as $id => $n)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="team_user_ids[]" value="{{ $id }}" @checked(in_array($id, $c->team_user_ids ?? [])) class="rounded border-gray-300 text-indigo-600">{{ $n }}</label>@endforeach</div></div>
                        <x-dm.field label="Notes" name="notes" type="textarea" rows="4" :value="$c->notes" />
                        <x-dm.btn>Save</x-dm.btn>
                    </form>
                </x-dm.card>
            @endif
        </div>
        <div class="space-y-6">
            <x-dm.card title="Notes">@if ($c->notes)<p class="whitespace-pre-line text-sm text-gray-700">{{ $c->notes }}</p>@else<p class="text-sm text-gray-500">No notes.</p>@endif
                <p class="mt-3 text-xs text-gray-500">Channels: {{ collect($c->channel_ids)->map(fn ($id) => $channels[$id]->name ?? null)->filter()->join(', ') ?: '—' }}</p></x-dm.card>
            <x-dm.card title="Milestones" flush>
                @forelse ($events as $e)<div class="border-b border-gray-100 px-5 py-2.5 text-sm last:border-0">{{ dm_date($e->date) }} · {{ $e->title }}</div>@empty<p class="px-5 py-4 text-sm text-gray-500">None. Add them from the Content Calendar.</p>@endforelse
            </x-dm.card>
            <x-dm.card title="Leads from this campaign" flush>
                @forelse ($c->leads->take(8) as $l)<div class="flex justify-between border-b border-gray-100 px-5 py-2.5 text-sm last:border-0"><span>{{ $l->anonymised ? 'Anonymised' : $l->name }}</span><span class="text-xs text-gray-500">{{ config('digital.lead_stages.'.$l->stage) }}</span></div>@empty<p class="px-5 py-4 text-sm text-gray-500">No leads yet.</p>@endforelse
            </x-dm.card>
            <x-dm.card title="History" flush>
                @foreach ($timeline as $t)<div class="border-b border-gray-100 px-5 py-2.5 text-xs last:border-0"><p class="text-sm">{{ $t->summary }}</p><p class="text-gray-500">{{ $t->user_name }} · {{ $t->created_at?->format('d M Y H:i') }}</p></div>@endforeach
            </x-dm.card>
        </div>
    </div>
</x-dm.layout>
