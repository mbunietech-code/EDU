<!doctype html>
<html><head><meta charset="utf-8"><title>HR report {{ $year }}</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111827; }
    h1 { font-size: 18px; margin: 0; } .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; }
    th, td { border-bottom: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; } th { background: #f9fafb; font-size: 10px; text-transform: uppercase; color: #6b7280; }
    .num { text-align: right; } .kpis td { width: 25%; border: 1px solid #e5e7eb; } .kpis strong { font-size: 15px; display: block; }
</style></head>
<body>
    <h1>MbunieHub · HR report {{ $year }}</h1>
    <p class="muted">Generated {{ now()->format('d M Y H:i') }}. Groups smaller than {{ $m['min'] }} people are masked.</p>
    <table class="kpis"><tr>
        <td>Headcount (Dec)<strong>{{ end($m['headcount']) }}</strong></td>
        <td>Turnover<strong>{{ $m['turnover'] }}%</strong></td>
        <td>Attendance<strong>{{ $m['attendanceRate'] ?? '—' }}{{ $m['attendanceRate'] !== null ? '%' : '' }}</strong></td>
        <td>Approved leave<strong>{{ $m['leaveDays'] }} days</strong></td>
    </tr></table>
    <table><thead><tr><th>Month</th>@foreach ($m['headcount'] as $k => $v)<th class="num">{{ $k }}</th>@endforeach</tr></thead>
        <tbody><tr><td>Headcount</td>@foreach ($m['headcount'] as $v)<td class="num">{{ $v }}</td>@endforeach</tr></tbody></table>
    <table><thead><tr><th>Department</th><th class="num">Active people</th></tr></thead><tbody>
        @foreach ($m['byDept'] as $k => $v)<tr><td>{{ $k }}</td><td class="num">{{ $v }}</td></tr>@endforeach</tbody></table>
    <table><thead><tr><th>Recruitment stage</th><th class="num">Applicants</th></tr></thead><tbody>
        @foreach ($m['funnel'] as $k => $v)<tr><td>{{ \App\Hr\Services\TalentService::STAGES[$k] }}</td><td class="num">{{ $v }}</td></tr>@endforeach</tbody></table>
</body></html>
