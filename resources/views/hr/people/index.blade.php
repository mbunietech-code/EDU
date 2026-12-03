<x-hr.layout title="People" module="people">
    <x-hr.page-head no="03" title="People directory" subtitle="Everyone who works with MbunieHub, in one secure people database.">
        @if (hr_can('hr.people.manage'))
            <x-hr.btn variant="secondary" icon="download" :href="route('hr.people.export')">Export permitted fields</x-hr.btn>
            <x-hr.btn variant="secondary" icon="upload" type="button" x-data x-on:click="$dispatch('open-modal', 'import')">Bulk import</x-hr.btn>
            <x-hr.btn icon="plus" :href="route('hr.people.create')">Add person</x-hr.btn>
        @endif
    </x-hr.page-head>
    <div class="mb-4 flex flex-wrap gap-2">
        <a href="{{ request()->fullUrlWithQuery(['type' => null, 'page' => null]) }}" class="rounded-full px-3 py-1 text-xs font-medium {{ ! $type ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200' }}">All ({{ $counts->sum() }})</a>
        @foreach (config('hr.worker_types') as $k => $v)
            <a href="{{ request()->fullUrlWithQuery(['type' => $k, 'page' => null]) }}" class="rounded-full px-3 py-1 text-xs font-medium {{ $type === $k ? 'bg-indigo-600 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200' }}">{{ $v }} ({{ $counts[$k] ?? 0 }})</a>
        @endforeach
    </div>
    <x-hr.card flush>
        <form method="GET" class="fin-filter border-b border-gray-100 p-4">
            <input type="hidden" name="type" value="{{ $type }}">
            <input name="q" value="{{ request('q') }}" placeholder="Search name, person ID, email" class="rounded-lg border-gray-300 text-sm sm:w-64" aria-label="Search">
            <select name="department" class="rounded-lg border-gray-300 text-sm" aria-label="Department"><option value="">All departments</option>@foreach ($departments as $id => $n)<option value="{{ $id }}" @selected((string) request('department') === (string) $id)>{{ $n }}</option>@endforeach</select>
            <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="">Current (not exited)</option>@foreach (\App\Hr\Models\Person::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $v }}</option>@endforeach</select>
            <x-hr.btn variant="secondary" icon="filter">Filter</x-hr.btn>
        </form>
        @if ($people->isEmpty())
            <x-hr.empty title="No people match" icon="users" />
        @else
            <div class="fin-scroll">
                <table class="fin-table">
                    <thead><tr><th>Person ID</th><th>Name</th><th>Worker type</th><th>Department</th><th>Position</th><th>Manager</th><th>Team account</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($people as $p)
                        <tr>
                            <td class="text-gray-500">{{ $p->staff_number }}</td>
                            <td><a class="fin-link" href="{{ route('hr.people.show', $p) }}">{{ $p->fullName() }}</a><span class="block text-xs text-gray-500">{{ $p->email }}</span></td>
                            <td>{{ $p->workerTypeLabel() }}</td>
                            <td>{{ $p->department?->name ?? '—' }}</td>
                            <td>{{ $p->position?->name ?? '—' }}</td>
                            <td>{{ $p->manager?->fullName() ?? '—' }}</td>
                            <td>
                                @if ($p->user)
                                    <span class="font-medium text-gray-900">{{ $p->user->name }}</span>
                                    <span class="block text-xs text-gray-500">{{ $p->user->email }}</span>
                                @else
                                    <span class="text-xs text-gray-400">Not linked</span>
                                @endif
                            </td>
                            <td><x-hr.badge :status="$p->status === 'exited' ? 'closed' : ($p->status === 'probation' ? 'pending' : 'active')" :label="\App\Hr\Models\Person::STATUSES[$p->status] ?? $p->status" /></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-100 px-5 py-3">{{ $people->links() }}</div>
        @endif
    </x-hr.card>
    <x-hr.modal name="import" title="Bulk import people">
        <form method="POST" action="{{ route('hr.people.import') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <p class="text-sm text-gray-600">CSV with columns: <code class="text-xs">first_name, last_name, email, phone, worker_type, department, position, hire_date</code>. Duplicates (same email, phone or national ID) are skipped and listed.</p>
            <x-hr.field label="CSV file" name="file" type="file" required accept=".csv,.txt" />
            <div class="flex justify-end"><x-hr.btn icon="upload">Import</x-hr.btn></div>
        </form>
    </x-hr.modal>
</x-hr.layout>
