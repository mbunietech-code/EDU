<x-hr.layout title="Assets" module="assets">
    <x-hr.page-head no="17" title="Assets & equipment" :subtitle="$manage ? 'Register, assign, return and track company equipment. Every hand-over gets a receipt.' : 'Equipment currently assigned to you.'">
        @if ($manage)<x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'asset')">Register asset</x-hr.btn>@endif
    </x-hr.page-head>
    @if ($manage)
        @php $counts = $assets->countBy('status'); @endphp
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <x-hr.kpi label="Assets" :value="$assets->count()" />
            <x-hr.kpi label="Assigned" :value="$counts['assigned'] ?? 0" />
            <x-hr.kpi label="Available" :value="$counts['available'] ?? 0" />
            <x-hr.kpi label="Overdue returns" :value="$overdue" :tone="$overdue ? 'bad' : 'default'" :hint="($counts['missing'] ?? 0).' missing'" />
        </div>
        <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['register' => 'Register', 'history' => 'Hand-over history']" /></div>
    @endif
    @if ($tab === 'history' && $manage)
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Receipt</th><th>Asset</th><th>Person</th><th>Out</th><th>Due back</th><th>Returned</th><th>Condition</th></tr></thead><tbody>
            @forelse ($history as $h)<tr><td>{{ $h->receipt_code ?? '—' }}</td><td>{{ $h->asset?->tag }} · {{ $h->asset?->name }}</td><td>{{ $h->staff?->fullName() }}</td><td>{{ hr_date($h->assigned_on) }}</td>
                <td class="{{ ! $h->returned_on && $h->due_back_on && $h->due_back_on->lt(today()) ? 'font-medium text-red-700' : '' }}">{{ hr_date($h->due_back_on) }}</td><td>{{ hr_date($h->returned_on) }}</td><td>{{ $h->condition_out ?? '—' }} → {{ $h->condition_in ?? '—' }}</td></tr>
            @empty<tr><td colspan="7" class="text-gray-500">No hand-overs yet.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @else
        @if ($manage)
            <form method="GET" class="fin-filter mb-4"><input type="hidden" name="tab" value="register">
                <input name="q" value="{{ request('q') }}" placeholder="Tag or name" class="rounded-lg border-gray-300 text-sm" aria-label="Search assets">
                <select name="status" class="rounded-lg border-gray-300 text-sm" aria-label="Status"><option value="">All statuses</option>@foreach (['available', 'assigned', 'repair', 'missing', 'retired'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach</select>
                <x-hr.btn variant="secondary" size="sm">Filter</x-hr.btn>
            </form>
        @endif
        <x-hr.card flush>
            @if ($assets->isEmpty())<x-hr.empty :title="$manage ? 'No assets match' : 'No equipment assigned to you'" icon="cube" />@else
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Tag</th><th>Asset</th><th>Category</th><th>Holder</th><th>Due back</th><th>Status</th>@if ($manage)<th class="text-right">Actions</th>@endif</tr></thead><tbody>
                @foreach ($assets as $a)
                    @php $cur = $a->assignments->first(); @endphp
                    <tr x-data="{ act: null }">
                        <td class="font-medium">{{ $a->tag }}</td><td>{{ $a->name }}@if ($a->serial)<p class="text-xs text-gray-500">S/N {{ $a->serial }}</p>@endif</td><td>{{ $a->category }}</td>
                        <td>{{ $cur?->staff?->fullName() ?? '—' }}</td><td>{{ hr_date($cur?->due_back_on) }}</td>
                        <td><x-hr.badge :status="['available' => 'active', 'assigned' => 'issued', 'missing' => 'overdue', 'repair' => 'pending'][$a->status] ?? 'draft'" :label="$a->status" /></td>
                        @if ($manage)
                            <td class="text-right">
                                <div class="flex flex-wrap justify-end gap-1">
                                    @if ($a->status === 'available')<button type="button" class="fin-link text-xs" @click="act = act === 'assign' ? null : 'assign'">Assign</button>@endif
                                    @if ($a->status === 'assigned')<button type="button" class="fin-link text-xs" @click="act = act === 'return' ? null : 'return'">Return</button><button type="button" class="fin-link text-xs" @click="act = act === 'transfer' ? null : 'transfer'">Transfer</button>@endif
                                    @if (! in_array($a->status, ['missing', 'retired']))<button type="button" class="text-xs text-gray-500 hover:text-red-600" @click="act = act === 'missing' ? null : 'missing'">Missing</button>@endif
                                </div>
                                <form x-show="act === 'assign'" x-cloak method="POST" action="{{ route('hr.assets.assign', $a) }}" class="mt-2 flex flex-wrap justify-end gap-1">@csrf
                                    <select name="staff_id" required class="rounded border-gray-300 py-1 text-xs" aria-label="Person"><option value="">Person…</option>@foreach ($peopleOptions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                                    <input type="date" name="due_back_on" class="rounded border-gray-300 py-1 text-xs" aria-label="Due back"><input name="condition" placeholder="Condition" class="w-24 rounded border-gray-300 py-1 text-xs" aria-label="Condition"><x-hr.btn size="sm">Assign</x-hr.btn></form>
                                <form x-show="act === 'return'" x-cloak method="POST" action="{{ route('hr.assets.return', $a) }}" class="mt-2 flex flex-wrap justify-end gap-1">@csrf
                                    <input name="condition" placeholder="Condition on return" class="w-32 rounded border-gray-300 py-1 text-xs" aria-label="Condition"><label class="flex items-center gap-1 text-xs"><input type="checkbox" name="damaged" value="1" class="rounded border-gray-300">Damaged</label><x-hr.btn size="sm">Return</x-hr.btn></form>
                                <form x-show="act === 'transfer'" x-cloak method="POST" action="{{ route('hr.assets.transfer', $a) }}" class="mt-2 flex justify-end gap-1">@csrf
                                    <select name="staff_id" required class="rounded border-gray-300 py-1 text-xs" aria-label="New holder"><option value="">New holder…</option>@foreach ($peopleOptions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select><x-hr.btn size="sm">Transfer</x-hr.btn></form>
                                <form x-show="act === 'missing'" x-cloak method="POST" action="{{ route('hr.assets.missing', $a) }}" class="mt-2 flex justify-end gap-1" data-confirm="Flag this asset as missing?">@csrf
                                    <input name="note" required placeholder="What happened" class="w-40 rounded border-gray-300 py-1 text-xs" aria-label="Note"><x-hr.btn size="sm" variant="danger">Flag</x-hr.btn></form>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody></table></div>
            @endif
        </x-hr.card>
    @endif
    @if ($manage)
        <x-hr.modal name="asset" title="Register asset">
            <form method="POST" action="{{ route('hr.assets.store') }}" class="space-y-4">@csrf
                <div class="grid grid-cols-2 gap-3"><x-hr.field label="Tag" name="tag" required placeholder="MH-LAP-010" /><x-hr.field label="Category" name="category" required :options="['Laptop' => 'Laptop', 'Phone' => 'Phone', 'Monitor' => 'Monitor', 'Access card' => 'Access card', 'Furniture' => 'Furniture', 'Other' => 'Other']" /></div>
                <x-hr.field label="Name" name="name" required placeholder="Dell Latitude 5440" />
                <div class="grid grid-cols-3 gap-3"><x-hr.field label="Serial" name="serial" /><x-hr.field label="Location" name="location" /><x-hr.field label="Value (TZS)" name="value" type="number" min="0" /></div>
                <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
        </x-hr.modal>
    @endif
</x-hr.layout>
