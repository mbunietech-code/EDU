@php use App\Digital\Services\CampaignService; @endphp
<x-dm.layout title="Campaigns" module="campaigns">
    <x-dm.page-head no="06" title="Campaign management" subtitle="Objectives, dates, channels and results. Officers draft; the DMO activates, pauses and closes.">
        <x-dm.btn variant="secondary" icon="chart" :href="route('dm.campaigns.compare', ['ids' => $list->take(3)->pluck('id')->all()])">Compare</x-dm.btn>
        @if (dm_can('digital.campaigns.draft'))<x-dm.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'campaign')">Create campaign</x-dm.btn>@endif
    </x-dm.page-head>
    <div class="mb-4 flex flex-wrap gap-2">
        @foreach (['' => 'All', 'active' => 'Active', 'in_review' => 'In review', 'draft' => 'Draft', 'paused' => 'Paused', 'closed' => 'Closed'] as $k => $l)
            <a href="{{ request()->fullUrlWithQuery(['status' => $k ?: null, 'page' => null]) }}" class="rounded-full px-3 py-1 text-sm {{ (string) $status === (string) $k ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 ring-1 ring-gray-300 hover:bg-gray-50' }}">{{ $l }}{{ $k ? ' ('.($counts[$k] ?? 0).')' : '' }}</a>
        @endforeach
        <form method="GET" class="ml-auto"><input type="hidden" name="status" value="{{ $status }}"><input name="q" value="{{ request('q') }}" placeholder="Search campaigns" class="rounded-lg border-gray-300 py-1.5 text-sm" aria-label="Search campaigns"></form>
    </div>
    @if ($list->isEmpty())
        <x-dm.card><x-dm.empty title="No campaigns" icon="megaphone" /></x-dm.card>
    @else
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @foreach ($list as $c)
                @php $r = $results[$c->id]; @endphp
                <a href="{{ route('dm.campaigns.show', $c) }}" class="block rounded-xl border border-gray-200 bg-white p-5 hover:border-indigo-300">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0"><p class="text-xs font-semibold text-gray-500">{{ $c->code }} · {{ CampaignService::OBJECTIVES[$c->objective] ?? $c->objective }}</p><p class="truncate text-base font-semibold">{{ $c->name }}</p>
                            <p class="text-xs text-gray-500">{{ dm_date($c->starts_on) }} – {{ dm_date($c->ends_on) }} · {{ collect($c->channel_ids)->map(fn ($id) => isset($channels[$id]) ? dm_platform($channels[$id]->platform) : null)->filter()->join(', ') ?: 'No channels' }}</p></div>
                        <x-dm.badge :status="$c->status" :label="str_replace('_', ' ', $c->status)" />
                    </div>
                    <dl class="mt-4 grid grid-cols-4 gap-2 text-center">
                        <div class="rounded-lg bg-gray-50 py-2"><dt class="text-[11px] text-gray-500">Reach</dt><dd class="text-sm font-semibold">{{ dm_num($r['reach']) }}</dd></div>
                        <div class="rounded-lg bg-gray-50 py-2"><dt class="text-[11px] text-gray-500">Clicks</dt><dd class="text-sm font-semibold">{{ dm_num($r['clicks']) }}</dd></div>
                        <div class="rounded-lg bg-gray-50 py-2"><dt class="text-[11px] text-gray-500">Leads</dt><dd class="text-sm font-semibold">{{ $r['leads'] }}</dd></div>
                        <div class="rounded-lg bg-gray-50 py-2"><dt class="text-[11px] text-gray-500">Spend</dt><dd class="text-sm font-semibold">{{ dm_num($r['spend']) }}</dd></div>
                    </dl>
                    @if ($r['progress'] !== null)
                        <div class="mt-3"><div class="flex justify-between text-xs text-gray-500"><span>Target: {{ number_format((float) $c->target_value) }} {{ strtolower(CampaignService::KPIS[$c->target_kpi] ?? '') }}</span><span>{{ $r['progress'] }}%</span></div>
                            <div class="mt-1 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-indigo-500" style="width: {{ $r['progress'] }}%"></div></div></div>
                    @endif
                </a>
            @endforeach
        </div>
        @if ($list->hasPages())<div class="mt-4">{{ $list->links() }}</div>@endif
    @endif
    @if (dm_can('digital.campaigns.draft'))
        <x-dm.modal name="campaign" title="Create campaign" width="max-w-2xl" :show="request('new') == 1">
            <form method="POST" action="{{ route('dm.campaigns.store') }}" class="space-y-4">@csrf
                <x-dm.field label="Name" name="name" required placeholder="January intake: Data Science" />
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Objective" name="objective" required :options="CampaignService::OBJECTIVES" /><x-dm.field label="Starts" name="starts_on" type="date" /><x-dm.field label="Ends" name="ends_on" type="date" /></div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Planned budget (TZS)" name="budget_planned" type="number" min="0" /><x-dm.field label="Target KPI" name="target_kpi" :options="CampaignService::KPIS" blank="—" /><x-dm.field label="Target value" name="target_value" type="number" min="0" /></div>
                <div><span class="mb-1 block text-sm font-medium text-gray-700">Channels</span><div class="flex flex-wrap gap-3">@foreach ($channelOptions as $id => $n)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="channel_ids[]" value="{{ $id }}" class="rounded border-gray-300 text-indigo-600">{{ $n }}</label>@endforeach</div></div>
                <div><span class="mb-1 block text-sm font-medium text-gray-700">Team</span><div class="flex flex-wrap gap-3">@foreach ($team as $id => $n)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="team_user_ids[]" value="{{ $id }}" class="rounded border-gray-300 text-indigo-600">{{ $n }}</label>@endforeach</div></div>
                <x-dm.field label="Notes (audience, message, ad sets, creatives, experiments)" name="notes" type="textarea" rows="4" />
                <p class="text-xs text-gray-500">{{ dm_can('digital.campaigns.manage') ? 'Saved as draft; activate it when ready.' : 'Saved as draft; activating sends it to the DMO.' }} Ads are activated on each platform; publishing APIs are not connected.</p>
                <div class="flex justify-end"><x-dm.btn>Save campaign</x-dm.btn></div></form>
        </x-dm.modal>
    @endif
</x-dm.layout>
