@php $fields = ['reach' => 'Reach', 'impressions' => 'Impressions', 'engagements' => 'Engagements', 'clicks' => 'Clicks', 'conversions' => 'Conversions']; @endphp
<x-dm.layout title="Analytics" module="analytics">
    <x-dm.page-head no="10" title="Analytics & insights" :subtitle="'Recorded metrics · '.($lastSync ? 'last data '.$lastSync->diffForHumans() : 'no data yet').(dm_can('digital.analytics.all') ? '' : ' · your assigned campaigns only')">
        @if (dm_can('digital.reports'))<x-dm.btn variant="secondary" icon="download" :href="route('dm.analytics.export', request()->query())">Export</x-dm.btn>@endif
        @if (dm_can('digital.content.create'))<x-dm.btn variant="secondary" icon="upload" type="button" x-data x-on:click="$dispatch('open-modal', 'import')">Import CSV</x-dm.btn><x-dm.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'metric')">Enter results</x-dm.btn>@endif
    </x-dm.page-head>
    <form method="GET" class="fin-filter mb-5">
        <input type="date" name="from" value="{{ $f['from'] }}" class="rounded-lg border-gray-300 text-sm" aria-label="From"><input type="date" name="to" value="{{ $f['to'] }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
        <select name="channel" class="rounded-lg border-gray-300 text-sm" aria-label="Channel"><option value="">All channels</option>@foreach ($channels as $id => $n)<option value="{{ $id }}" @selected($f['channel'] == $id)>{{ $n }}</option>@endforeach</select>
        <select name="campaign" class="rounded-lg border-gray-300 text-sm" aria-label="Campaign"><option value="">All campaigns</option>@foreach ($campaigns as $id => $n)<option value="{{ $id }}" @selected($f['campaign'] == $id)>{{ $n }}</option>@endforeach</select>
        <select name="metric" class="rounded-lg border-gray-300 text-sm" aria-label="Metric">@foreach ($fields as $k => $l)<option value="{{ $k }}" @selected($metric === $k)>{{ $l }}</option>@endforeach</select>
        <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="compare" value="1" @checked(request('compare')) class="rounded border-gray-300"> Compare periods</label>
        <x-dm.btn variant="secondary" size="sm">Apply</x-dm.btn>
    </form>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-6">
        @foreach ($fields as $k => $l)
            @php $chg = $prev[$k] ? round(($totals[$k] - $prev[$k]) / $prev[$k] * 100) : null; @endphp
            <x-dm.kpi :label="$l" :value="dm_num($totals[$k])" :hint="$chg !== null ? ($chg >= 0 ? '+' : '').$chg.'% vs previous' : 'No earlier data'" :tone="$chg === null ? 'default' : ($chg >= 0 ? 'good' : 'bad')" />
        @endforeach
        <x-dm.kpi label="Engagement rate" :value="$totals['engagement_rate'] !== null ? $totals['engagement_rate'].'%' : '—'" :hint="'CTR '.($totals['ctr'] !== null ? $totals['ctr'].'%' : '—')" />
    </div>
    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-dm.card :title="$fields[$metric].' over time'" :subtitle="$f['from'].' to '.$f['to'].(request('compare') ? ' vs '.$prevF['from'].' to '.$prevF['to'] : '')" class="xl:col-span-2">
            @php $sets = [['label' => 'This period', 'data' => array_values($series), 'color' => '#4f46e5']]; if ($prevSeries) { $sets[] = ['label' => 'Previous period', 'data' => $prevSeries, 'color' => '#cbd5e1']; } @endphp
            <x-dm.chart type="line" :money="false" :labels="array_keys($series)" :datasets="$sets" />
        </x-dm.card>
        <x-dm.card title="Channel comparison" :subtitle="$fields[$metric]">
            <x-dm.chart type="bar" :money="false" height="h-64" :labels="array_keys($byChannel)" :datasets="[['label' => $fields[$metric], 'data' => collect($byChannel)->pluck($metric)->all(), 'color' => '#4f46e5']]" />
        </x-dm.card>
    </div>
    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-dm.card title="Top content" subtitle="By engagements" flush class="xl:col-span-2"><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Post</th><th class="num">Reach</th><th class="num">Engagements</th><th class="num">Clicks</th></tr></thead><tbody>
            @forelse ($top as $t)<tr><td>@if (dm_can('digital.content.create'))<a class="fin-link" href="{{ route('dm.posts.show', $t['post']) }}">{{ $t['post']->title }}</a>@else{{ $t['post']->title }}@endif<p class="text-xs text-gray-500">{{ $t['post']->code }}</p></td><td class="num">{{ number_format($t['reach']) }}</td><td class="num">{{ number_format($t['engagements']) }}</td><td class="num">{{ number_format($t['clicks']) }}</td></tr>
            @empty<tr><td colspan="4" class="text-gray-500">No post-level results in this period.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>
        @if ($roi)
            <x-dm.card title="Return on spend" subtitle="Estimate: converted lead value vs approved spend">
                <dl class="fin-dl text-sm"><dt>Approved spend</dt><dd>{{ dm_money($roi['spend']) }}</dd><dt>Leads</dt><dd>{{ $roi['leads'] }}</dd><dt>Converted</dt><dd>{{ $roi['won'] }}</dd><dt>Converted value</dt><dd>{{ dm_money($roi['value']) }}</dd>
                    <dt>Cost per lead</dt><dd>{{ $roi['cpl'] ? dm_money($roi['cpl']) : '—' }}</dd><dt>Estimated ROI</dt><dd class="font-semibold">{{ $roi['roi'] !== null ? $roi['roi'].'%' : 'Not available' }}</dd></dl>
                <p class="mt-3 text-xs text-gray-500">Attribution is estimated from the source recorded on each lead. Platform conversion tracking is not connected.</p>
            </x-dm.card>
        @endif
    </div>
    <x-dm.card title="Recently entered" class="mt-6" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Date</th><th>Channel</th><th>Post</th><th class="num">Reach</th><th class="num">Engag.</th><th class="num">Clicks</th><th>Source</th></tr></thead><tbody>
        @forelse ($recent as $m)<tr><td>{{ dm_date($m->date) }}</td><td>{{ $m->channel?->name }}</td><td>{{ $m->post?->code ?? '—' }}</td><td class="num">{{ number_format($m->reach) }}</td><td class="num">{{ number_format($m->engagements) }}</td><td class="num">{{ number_format($m->clicks) }}</td><td>{{ $m->source }}</td></tr>
        @empty<tr><td colspan="7" class="text-gray-500">No metrics yet. Enter results or import a CSV from platform insights.</td></tr>@endforelse
    </tbody></table></div></x-dm.card>
    @if (dm_can('digital.content.create'))
        <x-dm.modal name="metric" title="Enter results" :show="request()->has('post')">
            <form method="POST" action="{{ route('dm.analytics.metrics') }}" class="space-y-4">@csrf
                <div class="grid grid-cols-2 gap-3"><x-dm.field label="Date" name="date" type="date" required :value="today()->subDay()->toDateString()" /><x-dm.field label="Channel" name="channel_id" required :options="$channels" blank="Choose…" /></div>
                <x-dm.field label="Post (optional)" name="post_id" :options="$posts->mapWithKeys(fn ($p) => [$p->id => $p->code.' · '.$p->title])->all()" blank="Channel total" :value="request('post')" />
                <x-dm.field label="Campaign (optional)" name="campaign_id" :options="$campaigns" blank="From the post" />
                <div class="grid grid-cols-3 gap-3">@foreach ($fields as $k => $l)<x-dm.field :label="$l" :name="$k" type="number" step="1" min="0" />@endforeach<x-dm.field label="Followers (now)" name="followers" type="number" step="1" min="0" /></div>
                <p class="text-xs text-gray-500">Copy the figures from the platform's insights. Saving the same date, channel and post again replaces the row.</p>
                <div class="flex justify-end"><x-dm.btn>Save</x-dm.btn></div></form>
        </x-dm.modal>
        <x-dm.modal name="import" title="Import metrics (CSV)">
            <form method="POST" action="{{ route('dm.analytics.import') }}" enctype="multipart/form-data" class="space-y-4">@csrf
                <x-dm.field label="CSV file" name="file" type="file" required />
                <pre class="overflow-x-auto rounded-lg bg-gray-50 p-3 text-xs">date,channel,post,reach,impressions,engagements,clicks,conversions</pre>
                <div class="flex justify-end"><x-dm.btn>Import</x-dm.btn></div></form>
        </x-dm.modal>
    @endif
</x-dm.layout>
