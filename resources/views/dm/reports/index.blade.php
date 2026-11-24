<x-dm.layout title="Reports" module="reports">
    <x-dm.page-head no="13" title="Reports & exports" subtitle="Daily, weekly, monthly, campaign and executive reports with sources, period, currency and limitations stated." />
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-dm.card title="Generate a report" class="lg:col-span-2">
            <form method="GET" action="{{ route('dm.reports.view') }}" class="space-y-4" x-data="{ type: 'weekly' }">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-5">
                    @foreach (['daily' => ['Daily', 'Yesterday'], 'weekly' => ['Weekly', 'Last 7 days'], 'monthly' => ['Monthly', 'Calendar month'], 'campaign' => ['Campaign', 'Whole campaign'], 'executive' => ['Executive', 'Summary for leaders']] as $k => [$l, $d])
                        <label class="cursor-pointer rounded-lg border p-3 text-sm" :class="type === '{{ $k }}' ? 'border-indigo-500 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50'"><input type="radio" name="type" value="{{ $k }}" x-model="type" class="sr-only"><span class="block font-semibold">{{ $l }}</span><span class="block text-xs text-gray-500">{{ $d }}</span></label>
                    @endforeach
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div x-show="type !== 'campaign'"><x-dm.field label="From" name="from" type="date" :value="today()->subDays(6)->toDateString()" /></div>
                    <div x-show="['weekly', 'executive'].includes(type)"><x-dm.field label="To" name="to" type="date" :value="today()->toDateString()" /></div>
                    <div x-show="type === 'campaign'"><x-dm.field label="Campaign" name="campaign" :options="$campaigns" blank="Choose…" /></div>
                </div>
                <x-dm.btn icon="report">Generate</x-dm.btn>
            </form>
        </x-dm.card>
        <x-dm.card title="Save as template">
            <form method="POST" action="{{ route('dm.reports.templates') }}" class="space-y-3">@csrf
                <x-dm.field label="Name" name="name" required placeholder="Monday leadership summary" />
                <x-dm.field label="Type" name="type" :options="['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'campaign' => 'Campaign', 'executive' => 'Executive']" value="weekly" />
                <x-dm.field label="Campaign" name="campaign" :options="$campaigns" blank="—" />
                <x-dm.btn variant="secondary" class="w-full">Save template</x-dm.btn>
            </form>
            <p class="mt-3 text-xs text-gray-500">Scheduled e-mail summaries are off in this build (no email is sent).</p>
        </x-dm.card>
    </div>
    <x-dm.card title="Saved templates" class="mt-6" flush>
        @forelse ($templates as $t)
            @php $q = ['type' => $t->type] + ($t->filters ?? []); @endphp
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-5 py-3 last:border-0">
                <div><p class="text-sm font-medium">{{ $t->name }}</p><p class="text-xs text-gray-500">{{ ucfirst($t->type) }} · {{ $t->creator?->name }}</p></div>
                <div class="flex gap-2"><x-dm.btn size="sm" variant="secondary" :href="route('dm.reports.view', $q)">Open</x-dm.btn><x-dm.btn size="sm" variant="secondary" icon="download" :href="route('dm.reports.download', ['format' => 'pdf'] + $q)">PDF</x-dm.btn><x-dm.btn size="sm" variant="secondary" :href="route('dm.reports.download', ['format' => 'csv'] + $q)">CSV</x-dm.btn></div>
            </div>
        @empty
            <x-dm.empty title="No templates yet" icon="report" />
        @endforelse
    </x-dm.card>
</x-dm.layout>
