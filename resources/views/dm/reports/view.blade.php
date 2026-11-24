<x-dm.layout :title="ucfirst($type).' report'" module="reports" :crumbs="[ucfirst($type).' report' => null]">
    <x-dm.page-head :title="ucfirst($type).' report'.($campaign ? ' · '.$campaign->name : '')" :subtitle="dm_date($f['from']).' – '.dm_date($f['to']).' · generated '.$generatedAt->format('d M Y H:i').' by '.$generatedBy">
        <x-dm.btn variant="secondary" icon="download" :href="route('dm.reports.download', ['format' => 'csv'] + $query)">CSV</x-dm.btn>
        <x-dm.btn icon="printer" :href="route('dm.reports.download', ['format' => 'pdf'] + $query)">PDF</x-dm.btn>
    </x-dm.page-head>
    <div class="mb-5 rounded-xl border border-gray-200 bg-white px-4 py-3 text-xs text-gray-600" x-data="{ copied: false }">
        <strong>Sources:</strong> recorded metrics (manual entry / CSV from platform insights), approved spend, leads. <strong>Currency:</strong> TZS. <strong>Limitations:</strong> no live platform API; attribution and ROI are estimates.
        <button type="button" class="fin-link ml-2" @click="navigator.clipboard?.writeText(location.href); copied = true">Share link</button><span x-show="copied" x-cloak class="ml-1 text-emerald-700">copied (viewers need report access)</span>
    </div>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-5">
        @foreach (['reach' => 'Reach', 'impressions' => 'Impressions', 'engagements' => 'Engagements', 'clicks' => 'Clicks', 'conversions' => 'Conversions'] as $k => $l)
            @php $chg = $prev[$k] ? round(($totals[$k] - $prev[$k]) / $prev[$k] * 100) : null; @endphp
            <x-dm.kpi :label="$l" :value="dm_num($totals[$k])" :hint="$chg !== null ? ($chg >= 0 ? '+' : '').$chg.'% vs previous period' : 'No earlier data'" />
        @endforeach
    </div>
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-dm.card title="Money and leads">
            <dl class="fin-dl text-sm"><dt>Posts published</dt><dd>{{ $posts }}</dd><dt>Approved spend</dt><dd>{{ dm_money($roi['spend']) }}</dd><dt>New leads</dt><dd>{{ $roi['leads'] }}</dd><dt>Converted</dt><dd>{{ $roi['won'] }}</dd>
                <dt>Cost per lead</dt><dd>{{ $roi['cpl'] ? dm_money($roi['cpl']) : '—' }}</dd><dt>Estimated ROI</dt><dd>{{ $roi['roi'] !== null ? $roi['roi'].'%' : '—' }}</dd></dl>
        </x-dm.card>
        <x-dm.card title="By channel" flush class="lg:col-span-2"><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Channel</th><th class="num">Reach</th><th class="num">Engagements</th><th class="num">Clicks</th><th class="num">Conversions</th></tr></thead><tbody>
            @forelse ($byChannel as $n => $v)<tr><td>{{ $n }}</td><td class="num">{{ number_format($v['reach']) }}</td><td class="num">{{ number_format($v['engagements']) }}</td><td class="num">{{ number_format($v['clicks']) }}</td><td class="num">{{ number_format($v['conversions']) }}</td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No metrics in this period.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>
    </div>
    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-dm.card title="Top content" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Post</th><th class="num">Engagements</th><th class="num">Reach</th></tr></thead><tbody>
            @forelse ($top as $t)<tr><td>{{ $t['post']->title }}</td><td class="num">{{ number_format($t['engagements']) }}</td><td class="num">{{ number_format($t['reach']) }}</td></tr>@empty<tr><td colspan="3" class="text-gray-500">No post-level data.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>
        <x-dm.card title="Lead pipeline (new in period)" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Stage</th><th class="num">Leads</th></tr></thead><tbody>
            @forelse (config('digital.lead_stages') as $k => $l)<tr><td>{{ $l }}</td><td class="num">{{ $leadStages[$k] ?? 0 }}</td></tr>@empty<tr><td colspan="2"></td></tr>@endforelse
        </tbody></table></div></x-dm.card>
    </div>
    @if ($spend->isNotEmpty())
        <x-dm.card title="Spend lines" class="mt-6" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Date</th><th>Campaign</th><th>Description</th><th class="num">Amount</th></tr></thead><tbody>
            @foreach ($spend as $s)<tr><td>{{ dm_date($s->date) }}</td><td>{{ $s->campaign?->name ?? '—' }}</td><td>{{ $s->description }}</td><td class="num">{{ dm_money($s->amount) }}</td></tr>@endforeach
        </tbody></table></div></x-dm.card>
    @endif
</x-dm.layout>
