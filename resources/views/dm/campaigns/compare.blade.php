<x-dm.layout title="Compare campaigns" module="campaigns" :crumbs="['Compare' => null]">
    <x-dm.page-head title="Compare campaigns" subtitle="Up to four campaigns side by side. Results come from recorded metrics, leads and approved spend." />
    <form method="GET" class="fin-filter mb-5">
        @for ($i = 0; $i < 4; $i++)
            <select name="ids[]" class="rounded-lg border-gray-300 text-sm" aria-label="Campaign {{ $i + 1 }}"><option value="">—</option>@foreach ($all as $id => $n)<option value="{{ $id }}" @selected(($ids[$i] ?? null) == $id)>{{ $n }}</option>@endforeach</select>
        @endfor
        <x-dm.btn variant="secondary" size="sm">Compare</x-dm.btn>
    </form>
    @if ($list->isEmpty())
        <x-dm.card><x-dm.empty title="Choose campaigns to compare" icon="chart" /></x-dm.card>
    @else
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Metric</th>@foreach ($list as $c)<th class="num">{{ $c->name }}</th>@endforeach</tr></thead><tbody>
            @foreach (['reach' => 'Reach', 'impressions' => 'Impressions', 'engagements' => 'Engagements', 'clicks' => 'Clicks', 'conversions' => 'Conversions', 'leads' => 'Leads', 'won' => 'Converted leads'] as $k => $l)
                @php $best = $list->max(fn ($c) => $results[$c->id][$k]); @endphp
                <tr><td>{{ $l }}</td>@foreach ($list as $c)<td class="num {{ $best > 0 && $results[$c->id][$k] === $best ? 'font-semibold text-emerald-700' : '' }}">{{ number_format($results[$c->id][$k]) }}</td>@endforeach</tr>
            @endforeach
            <tr><td>Spend (approved)</td>@foreach ($list as $c)<td class="num">{{ dm_money($results[$c->id]['spend']) }}</td>@endforeach</tr>
            <tr><td>Cost per lead</td>@foreach ($list as $c)<td class="num">{{ $results[$c->id]['cpl'] ? dm_money($results[$c->id]['cpl']) : '—' }}</td>@endforeach</tr>
            <tr><td>Estimated ROI</td>@foreach ($list as $c)<td class="num">{{ $results[$c->id]['roi'] !== null ? $results[$c->id]['roi'].'%' : '—' }}</td>@endforeach</tr>
            <tr><td>Status</td>@foreach ($list as $c)<td class="num"><x-dm.badge :status="$c->status" :label="str_replace('_', ' ', $c->status)" /></td>@endforeach</tr>
        </tbody></table></div></x-dm.card>
        <x-dm.card title="Leads and clicks" class="mt-6">
            <x-dm.chart type="bar" :money="false" :labels="$list->pluck('name')->all()" :datasets="[['label' => 'Clicks', 'data' => $list->map(fn ($c) => $results[$c->id]['clicks'])->all(), 'color' => '#4f46e5'], ['label' => 'Leads', 'data' => $list->map(fn ($c) => $results[$c->id]['leads'])->all(), 'color' => '#0ea5e9']]" />
        </x-dm.card>
    @endif
</x-dm.layout>
