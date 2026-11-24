<x-hr.layout title="HR reports" module="reports">
    <x-hr.page-head no="20" title="HR reports & analytics" subtitle="Headcount, turnover, absence and recruitment. Groups smaller than {{ $m['min'] }} people are masked to protect privacy.">
        <x-hr.btn variant="secondary" icon="download" :href="route('hr.reports.export', ['format' => 'csv', 'year' => $year, 'department' => $dept])">CSV</x-hr.btn>
        <x-hr.btn variant="secondary" icon="printer" :href="route('hr.reports.export', ['format' => 'pdf', 'year' => $year, 'department' => $dept])">PDF</x-hr.btn>
    </x-hr.page-head>
    <form method="GET" class="fin-filter mb-5"><input type="hidden" name="tab" value="{{ $tab }}">
        <select name="year" class="rounded-lg border-gray-300 text-sm" aria-label="Year">@foreach (range(today()->year, today()->year - 4) as $y)<option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>@endforeach</select>
        <select name="department" class="rounded-lg border-gray-300 text-sm" aria-label="Department"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}" @selected((int) $dept === (int) $id)>{{ $n }}</option>@endforeach</select>
        <x-hr.btn variant="secondary" size="sm">Apply</x-hr.btn>
    </form>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-hr.kpi label="Headcount (Dec)" :value="end($m['headcount'])" :hint="'Year '.$year" />
        <x-hr.kpi label="Turnover" :value="$m['turnover'].'%'" :hint="$m['exits'].' completed exits'" :tone="$m['turnover'] > 15 ? 'bad' : 'default'" />
        <x-hr.kpi label="Attendance rate" :value="$m['attendanceRate'] !== null ? $m['attendanceRate'].'%' : '—'" :hint="$m['lateRate'] !== null ? $m['lateRate'].'% late' : 'No records'" />
        <x-hr.kpi label="Approved leave" :value="rtrim(rtrim(number_format($m['leaveDays'], 1), '0'), '.').' days'" hint="Active people" />
    </div>
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['headcount' => 'Headcount', 'mix' => 'Workforce mix', 'recruitment' => 'Recruitment funnel']" /></div>
    @if ($tab === 'headcount')
        <x-hr.card title="Headcount by month" :subtitle="$year">
            <x-hr.chart type="line" :money="false" :labels="array_keys($m['headcount'])" :datasets="[['label' => 'People', 'data' => array_values($m['headcount']), 'color' => '#4f46e5']]" />
        </x-hr.card>
    @elseif ($tab === 'mix')
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-hr.card title="By department" flush><table class="fin-table"><thead><tr><th>Department</th><th class="num">Active people</th></tr></thead><tbody>
                @forelse ($m['byDept'] as $k => $v)<tr><td>{{ $k }}</td><td class="num">{{ $v }}</td></tr>@empty<tr><td colspan="2" class="text-gray-500">No active people.</td></tr>@endforelse
            </tbody></table></x-hr.card>
            <x-hr.card title="By worker type">
                <x-hr.chart type="doughnut" :money="false" height="h-56" :labels="$m['byType']->keys()->all()" :datasets="[['label' => 'People', 'data' => $m['byType']->values()->all()]]" />
            </x-hr.card>
        </div>
    @else
        <x-hr.card title="Applicants by stage" :subtitle="'Applications received in '.$year">
            <div class="space-y-3">
                @php $max = max(1, $m['funnel']->max()); @endphp
                @foreach ($m['funnel'] as $stage => $n)
                    <div class="flex items-center gap-3 text-sm"><span class="w-24 text-gray-600">{{ \App\Hr\Services\TalentService::STAGES[$stage] }}</span>
                        <div class="h-3 flex-1 rounded-full bg-gray-100"><div class="h-3 rounded-full {{ $stage === 'rejected' ? 'bg-gray-400' : 'bg-indigo-500' }}" style="width: {{ round($n / $max * 100) }}%"></div></div><span class="w-10 text-right font-medium">{{ $n }}</span></div>
                @endforeach
            </div>
        </x-hr.card>
    @endif
</x-hr.layout>
