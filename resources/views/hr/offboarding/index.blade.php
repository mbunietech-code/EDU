<x-hr.layout title="Offboarding" module="offboarding">
    <x-hr.page-head no="18" title="Offboarding & exit" subtitle="Clearance across HR, manager, IT, Finance and assets. An exit closes only when mandatory clearances are done or an exception is approved.">
        <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'exit')">Start exit</x-hr.btn>
    </x-hr.page-head>
    <x-hr.tabs :active="$tab" :tabs="['open' => 'Open exits', 'closed' => 'Completed']" />
    @if ($cases->isEmpty())
        <x-hr.card><x-hr.empty :title="$tab === 'open' ? 'No open exits' : 'No completed exits'" icon="logout" /></x-hr.card>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($cases as $c)
                @php $done = $c->tasks->where('status', 'completed')->count(); $all = max(1, $c->tasks->count()); $daysLeft = today()->diffInDays($c->last_day, false); @endphp
                <a href="{{ route('hr.offboarding.show', $c) }}" class="block rounded-xl border border-gray-200 bg-white p-5 hover:border-indigo-300">
                    <div class="flex items-start justify-between gap-2"><div><p class="text-sm font-semibold">{{ $c->staff?->fullName() }}</p><p class="text-xs text-gray-500">{{ $c->code }} · {{ ucfirst(str_replace('_', ' ', $c->exit_type)) }}</p></div>
                        <x-hr.badge :status="$c->status === 'open' ? ($daysLeft < 0 ? 'overdue' : 'open') : 'approved'" :label="$c->status === 'open' ? ($daysLeft < 0 ? 'Past last day' : $daysLeft.' days left') : 'Completed'" /></div>
                    <p class="mt-3 text-xs text-gray-500">Last day {{ hr_date($c->last_day) }} · {{ $done }}/{{ $c->tasks->count() }} clearances</p>
                    <div class="mt-2 h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full bg-indigo-500" style="width: {{ round($done / $all * 100) }}%"></div></div>
                </a>
            @endforeach
        </div>
    @endif
    <x-hr.modal name="exit" title="Start exit">
        <form method="POST" action="{{ route('hr.offboarding.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Person" name="staff_id" required :options="$peopleOptions" blank="Choose…" />
            <x-hr.field label="Exit type" name="exit_type" required :options="['resignation' => 'Resignation', 'termination' => 'Termination', 'end_of_contract' => 'End of contract', 'retirement' => 'Retirement', 'other' => 'Other']" />
            <div class="grid grid-cols-2 gap-3"><x-hr.field label="Notice date" name="notice_date" type="date" :value="today()->toDateString()" /><x-hr.field label="Last working day" name="last_day" type="date" required /></div>
            <x-hr.field label="Reason" name="reason" type="textarea" />
            <p class="text-xs text-gray-500">Clearance tasks are created automatically, including one per asset the person still holds.</p>
            <div class="flex justify-end"><x-hr.btn>Start exit</x-hr.btn></div></form>
    </x-hr.modal>
</x-hr.layout>
