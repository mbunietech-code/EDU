<x-dm.layout title="Dashboard" module="dashboard">
    <x-dm.page-head no="01" title="Marketing overview" :subtitle="today()->format('l, d M Y').' · '.($lastSync ? 'last data '.$lastSync->diffForHumans() : 'no metrics recorded yet')">
        @if (dm_can('digital.reports'))<x-dm.btn variant="secondary" icon="download" :href="route('dm.dashboard.export', request()->query())">Export</x-dm.btn>@endif
        @if (dm_can('digital.campaigns.draft'))<x-dm.btn variant="secondary" icon="megaphone" :href="route('dm.campaigns.index', ['new' => 1])">New campaign</x-dm.btn>@endif
        @if (dm_can('digital.content.create'))<x-dm.btn icon="plus" :href="route('dm.posts.create')">Create post</x-dm.btn>@endif
    </x-dm.page-head>

    <form method="GET" class="fin-filter mb-5">
        <input type="date" name="from" value="{{ $f['from'] }}" class="rounded-lg border-gray-300 text-sm" aria-label="From">
        <input type="date" name="to" value="{{ $f['to'] }}" class="rounded-lg border-gray-300 text-sm" aria-label="To">
        <select name="channel" class="rounded-lg border-gray-300 text-sm" aria-label="Channel"><option value="">All channels</option>@foreach ($channels as $id => $n)<option value="{{ $id }}" @selected($f['channel'] == $id)>{{ $n }}</option>@endforeach</select>
        <x-dm.btn variant="secondary" size="sm">Apply</x-dm.btn>
    </form>

    @if ($kpi['failed'])
        <a href="{{ route('dm.posts.index', ['tab' => 'failed']) }}" class="mb-4 flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900"><x-dm.icon name="alert" class="h-5 w-5" />{{ $kpi['failed'] }} post(s) failed to go out. Retry or publish them by hand.</a>
    @endif

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-dm.kpi label="Scheduled posts" :value="$kpi['scheduled']" hint="Waiting to go live" :href="dm_can('digital.content.create') ? route('dm.posts.index', ['tab' => 'scheduled']) : null" />
        <x-dm.kpi label="Active campaigns" :value="$kpi['campaigns']" hint="Running now" :href="route('dm.campaigns.index', ['status' => 'active'])" />
        <x-dm.kpi label="Ad spend this month" :value="dm_money($kpi['spend'])" hint="Approved by marketing" :href="dm_can('digital.spend') || dm_can('digital.budget') ? route('dm.budgets.index', ['tab' => 'spend']) : null" />
        <x-dm.kpi label="New leads" :value="$kpi['leads']" hint="In the selected period" :href="dm_can('digital.leads') ? route('dm.leads.index') : null" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-dm.card title="Performance trend" subtitle="Engagements and reach from recorded metrics" class="xl:col-span-2">
            @php $chg = fn ($k) => $prev[$k] ? round(($totals[$k] - $prev[$k]) / $prev[$k] * 100) : null; @endphp
            <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                @foreach (['reach' => 'Reach', 'engagements' => 'Engagements', 'clicks' => 'Clicks', 'conversions' => 'Conversions'] as $k => $l)
                    <div><p class="text-xs text-gray-500">{{ $l }}</p><p class="text-lg font-semibold">{{ dm_num($totals[$k]) }}</p>
                        @if (($c = $chg($k)) !== null)<p class="text-xs {{ $c >= 0 ? 'text-emerald-700' : 'text-red-700' }}">{{ $c >= 0 ? '+' : '' }}{{ $c }}% vs previous</p>@else<p class="text-xs text-gray-400">no earlier data</p>@endif</div>
                @endforeach
            </div>
            <x-dm.chart type="line" :money="false" :labels="array_keys($trend)" :datasets="[['label' => 'Engagements', 'data' => array_values($trend), 'color' => '#4f46e5'], ['label' => 'Reach', 'data' => array_values($reachTrend), 'color' => '#0ea5e9']]" />
            <p class="mt-2 text-xs text-gray-500">Figures are entered or imported from platform insights. Live sync needs approved platform APIs.</p>
        </x-dm.card>
        <x-dm.card title="Upcoming posts" flush>
            @forelse ($upcoming as $p)
                <a href="{{ route('dm.posts.show', $p) }}" class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50">
                    <span class="w-12 shrink-0 text-center"><span class="block text-[11px] font-semibold uppercase text-gray-500">{{ $p->scheduled_at->format('D') }}</span><span class="block text-sm font-bold">{{ $p->scheduled_at->format('H:i') }}</span></span>
                    <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium">{{ $p->title }}</span><span class="block text-xs text-gray-500">{{ $p->scheduled_at->format('d M') }} · {{ $p->code }}</span></span>
                    <x-dm.badge :status="$p->status" :label="config('digital.post_statuses.'.$p->status)" />
                </a>
            @empty
                <x-dm.empty title="Nothing scheduled" icon="calendar" />
            @endforelse
        </x-dm.card>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-dm.card title="Waiting for my review" flush>
            @forelse ($inbox as $a)
                <a href="{{ route('dm.approvals.index') }}" class="block border-b border-gray-100 px-5 py-3 text-sm last:border-0 hover:bg-gray-50"><span class="font-medium">{{ $a->title }}</span><span class="block text-xs text-gray-500">{{ ucfirst($a->approvable_type) }} · {{ $a->requester?->name }} · {{ $a->created_at->diffForHumans() }}</span></a>
            @empty
                <x-dm.empty title="Nothing to review" icon="check" />
            @endforelse
        </x-dm.card>
        <x-dm.card title="My tasks" flush>
            @forelse ($myTasks as $t)
                <a href="{{ route('dm.tasks.index', ['open' => $t->id]) }}" class="flex items-center justify-between border-b border-gray-100 px-5 py-3 text-sm last:border-0 hover:bg-gray-50"><span class="truncate">{{ $t->title }}</span><span class="text-xs {{ $t->due_on && $t->due_on->lt(today()) ? 'font-semibold text-red-700' : 'text-gray-500' }}">{{ dm_date($t->due_on, 'd M') }}</span></a>
            @empty
                <x-dm.empty title="No open tasks" icon="tasks" />
            @endforelse
        </x-dm.card>
        <x-dm.card title="Recent activity" flush>
            @forelse ($activity as $l)
                <div class="border-b border-gray-100 px-5 py-2.5 text-sm last:border-0"><p class="truncate">{{ $l->summary }}</p><p class="text-xs text-gray-500">{{ $l->user_name }} · {{ $l->created_at?->diffForHumans() }}</p></div>
            @empty
                <x-dm.empty title="No activity yet" icon="clock" />
            @endforelse
        </x-dm.card>
    </div>
</x-dm.layout>
