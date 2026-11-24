<!doctype html>
<html><head><meta charset="utf-8"><title>{{ ucfirst($type) }} report</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
    h1 { font-size: 18px; margin: 0; } h2 { font-size: 13px; margin: 16px 0 4px; } .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin-top: 6px; }
    th, td { border-bottom: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; } th { background: #f9fafb; font-size: 10px; text-transform: uppercase; color: #6b7280; }
    .num { text-align: right; } .kpis td { width: 20%; border: 1px solid #e5e7eb; } .kpis strong { font-size: 15px; display: block; }
    .note { margin-top: 8px; padding: 6px 8px; background: #f9fafb; border: 1px solid #e5e7eb; font-size: 10px; }
</style></head>
<body>
    <h1>MbunieHub · Digital Marketing · {{ ucfirst($type) }} report{{ $campaign ? ' · '.$campaign->name : '' }}</h1>
    <p class="muted">Period {{ $f['from'] }} to {{ $f['to'] }} · generated {{ $generatedAt->format('d M Y H:i') }} (Africa/Dar_es_Salaam) by {{ $generatedBy }}</p>
    <div class="note">Sources: recorded metrics (manual / CSV from platform insights), approved spend, leads. Currency: TZS. Limitations: no live platform API; attribution and ROI are estimates.</div>
    <table class="kpis"><tr>
        @foreach (['reach' => 'Reach', 'impressions' => 'Impressions', 'engagements' => 'Engagements', 'clicks' => 'Clicks', 'conversions' => 'Conversions'] as $k => $l)
            <td>{{ $l }}<strong>{{ number_format($totals[$k]) }}</strong><span class="muted">prev {{ number_format($prev[$k]) }}</span></td>
        @endforeach
    </tr></table>
    <h2>Money and leads</h2>
    <table><tr><td>Posts published</td><td class="num">{{ $posts }}</td><td>Approved spend</td><td class="num">TZS {{ number_format($roi['spend']) }}</td></tr>
        <tr><td>New leads</td><td class="num">{{ $roi['leads'] }}</td><td>Converted</td><td class="num">{{ $roi['won'] }}</td></tr>
        <tr><td>Cost per lead</td><td class="num">{{ $roi['cpl'] ? 'TZS '.number_format($roi['cpl']) : '—' }}</td><td>Estimated ROI</td><td class="num">{{ $roi['roi'] !== null ? $roi['roi'].'%' : '—' }}</td></tr></table>
    <h2>By channel</h2>
    <table><thead><tr><th>Channel</th><th class="num">Reach</th><th class="num">Engagements</th><th class="num">Clicks</th><th class="num">Conversions</th></tr></thead><tbody>
        @forelse ($byChannel as $n => $v)<tr><td>{{ $n }}</td><td class="num">{{ number_format($v['reach']) }}</td><td class="num">{{ number_format($v['engagements']) }}</td><td class="num">{{ number_format($v['clicks']) }}</td><td class="num">{{ number_format($v['conversions']) }}</td></tr>@empty<tr><td colspan="5">No metrics in this period.</td></tr>@endforelse
    </tbody></table>
    <h2>Top content</h2>
    <table><thead><tr><th>Post</th><th class="num">Engagements</th><th class="num">Reach</th></tr></thead><tbody>
        @forelse ($top as $t)<tr><td>{{ $t['post']->code }} · {{ $t['post']->title }}</td><td class="num">{{ number_format($t['engagements']) }}</td><td class="num">{{ number_format($t['reach']) }}</td></tr>@empty<tr><td colspan="3">No post-level data.</td></tr>@endforelse
    </tbody></table>
</body></html>
