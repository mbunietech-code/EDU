<x-hr.layout title="Dashboard" module="dashboard">
    <x-hr.page-head no="01" title="HR overview" :subtitle="now()->format('l, d M Y').' · counts from live records, filtered by your access'">
        <form method="GET" class="flex items-center gap-2">
            <select name="department" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Department">
                <option value="">All departments</option>
                @foreach ($departments as $id => $n)<option value="{{ $id }}" @selected($dept === $id)>{{ $n }}</option>@endforeach
            </select>
        </form>
        @if (hr_can('hr.reports') || hr_can('hr.people.view'))<x-hr.btn variant="secondary" icon="download" :href="route('hr.dashboard.export')">Export</x-hr.btn>@endif
    </x-hr.page-head>

    <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <x-hr.kpi label="Active people" :value="$active" :hint="'+'.$newThisQuarter.' joined in the last 3 months'" :href="route('hr.people.index')" />
        <x-hr.kpi label="Present today" :value="$present" :hint="round($present / $scheduled * 100).'% of scheduled'" :href="route('hr.attendance.index')" />
        <x-hr.kpi label="Pending leave" :value="$pendingLeave" hint="Needs review" :tone="$pendingLeave ? 'warn' : 'default'" :href="route('hr.leave.index', ['status' => 'pending'])" />
        <x-hr.kpi label="Expiring contracts" :value="$expiring" hint="Within 30 days" :tone="$expiring ? 'bad' : 'default'" :href="route('hr.documents.index', ['tab' => 'expiry'])" />
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-hr.card title="Attendance trend" subtitle="Present or late as % of logged weekdays, last 8 weeks" class="xl:col-span-2">
            <x-hr.chart type="line" :money="false" :labels="array_keys($trend)" :datasets="[['label' => 'Attendance %', 'data' => array_values($trend), 'color' => '#4f46e5']]" />
        </x-hr.card>
        <x-hr.card title="People by category" subtitle="All active workers">
            @php $labels = collect($mix)->keys()->map(fn ($k) => config('hr.worker_types.'.$k, $k))->all(); @endphp
            <x-hr.chart type="doughnut" :money="false" height="h-56" :labels="$labels" :datasets="[['label' => 'People', 'data' => array_values($mix)]]" />
        </x-hr.card>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-hr.card title="Action center" subtitle="Approvals you can decide" flush>
            <x-slot:actions><a href="{{ route('hr.approvals.index') }}" class="fin-link text-xs">View queue</a></x-slot:actions>
            @forelse ($approvals as $a)
                <a href="{{ route('hr.approvals.index') }}" class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block truncate font-medium text-gray-900">{{ $a->title }}</span><span class="text-xs text-gray-500">{{ $a->requester?->name }} · {{ $a->created_at->diffForHumans() }}</span></span>
                    <x-hr.badge status="pending" />
                </a>
            @empty
                <x-hr.empty title="Nothing waiting for you" icon="check" />
            @endforelse
        </x-hr.card>
        <x-hr.card title="My tasks" flush>
            <x-slot:actions><a href="{{ route('hr.tasks') }}" class="fin-link text-xs">All tasks</a></x-slot:actions>
            @forelse ($tasks as $t)
                <a href="{{ $t['url'] }}" class="block border-b border-gray-100 px-5 py-3 text-sm last:border-0 hover:bg-gray-50"><span class="block font-medium text-gray-900">{{ $t['title'] }}</span><span class="text-xs text-gray-500">{{ $t['meta'] }}</span></a>
            @empty
                <x-hr.empty title="No open tasks" icon="tasks" />
            @endforelse
        </x-hr.card>
        <x-hr.card title="Next 14 days" flush>
            <x-slot:actions><a href="{{ route('hr.calendar') }}" class="fin-link text-xs">Calendar</a></x-slot:actions>
            @forelse ($events as $e)
                <div class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span class="w-14 shrink-0 text-xs font-semibold uppercase text-indigo-600">{{ $e->starts_on->format('d M') }}</span><span class="truncate">{{ $e->title }}</span></div>
            @empty
                <x-hr.empty title="No upcoming events" icon="calendar" />
            @endforelse
        </x-hr.card>
    </div>
</x-hr.layout>
