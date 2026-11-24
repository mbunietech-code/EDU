<x-hr.layout title="Policies" module="policies">
    <x-hr.page-head no="21" title="Policies & compliance" subtitle="Versioned policies with staff acknowledgement. Old versions stay in history.">
        @if ($manage)<x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'policy')">New policy</x-hr.btn>@endif
    </x-hr.page-head>
    @php
        $current = $policies->map(fn ($p) => $p->versions->firstWhere('status', 'current'))->filter();
        $toAck = $me ? $current->filter(fn ($v) => $v->requires_ack && ! in_array($v->id, $myAcks)) : collect();
    @endphp
    @if ($toAck->isNotEmpty())<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">You have {{ $toAck->count() }} policy acknowledgement(s) outstanding.</div>@endif
    <x-hr.tabs :active="$tab" :tabs="$manage ? ['library' => 'Policy library', 'compliance' => 'Acknowledgement status'] : ['library' => 'Policy library']" />
    @if ($tab === 'compliance' && $manage)
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Policy</th><th>Current version</th><th>Effective</th><th class="num">Acknowledged</th><th>Coverage</th></tr></thead><tbody>
            @forelse ($policies as $p)@php $v = $p->versions->firstWhere('status', 'current'); $pct = $v && $active ? round($v->acks_count / $active * 100) : 0; @endphp
                <tr><td>{{ $p->code }} · {{ $p->title }}</td><td>{{ $v ? 'v'.$v->version : 'Not published' }}</td><td>{{ hr_date($v?->effective_on) }}</td><td class="num">{{ $v ? $v->acks_count.'/'.$active : '—' }}</td>
                    <td>@if ($v && $v->requires_ack)<div class="flex items-center gap-2"><div class="h-1.5 w-28 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $pct < 80 ? 'bg-amber-500' : 'bg-emerald-500' }}" style="width: {{ $pct }}%"></div></div><span class="text-xs">{{ $pct }}%</span></div>@else<span class="text-xs text-gray-500">No acknowledgement needed</span>@endif</td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No policies.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @else
        <div class="space-y-4">
            @forelse ($policies as $p)
                @php $v = $p->versions->firstWhere('status', 'current'); $acked = $v && in_array($v->id, $myAcks); @endphp
                <x-hr.card x-data="{ open: false, hist: false }">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div><p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ $p->code }}{{ $p->category ? ' · '.$p->category : '' }}</p><h3 class="text-base font-semibold">{{ $p->title }}</h3>
                            <p class="text-xs text-gray-500">{{ $v ? 'Version '.$v->version.', effective '.hr_date($v->effective_on) : 'No published version yet' }}</p></div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($v)<x-hr.btn size="sm" variant="secondary" type="button" @click="open = !open" x-text="open ? 'Hide' : 'Read'">Read</x-hr.btn>@endif
                            @if ($v && $me && $v->requires_ack)
                                @if ($acked)<x-hr.badge status="approved" label="Acknowledged" />@else<form method="POST" action="{{ route('hr.policies.ack', $v) }}">@csrf<x-hr.btn size="sm" icon="tick">Acknowledge</x-hr.btn></form>@endif
                            @endif
                            @if ($manage)<x-hr.btn size="sm" variant="ghost" type="button" @click="hist = !hist">Versions ({{ $p->versions->count() }})</x-hr.btn>@endif
                        </div>
                    </div>
                    @if ($v)<div x-show="open" x-cloak class="mt-4 whitespace-pre-line rounded-lg bg-gray-50 p-4 text-sm text-gray-700">{{ $v->body }}</div>@endif
                    @if ($manage)
                        <div x-show="hist" x-cloak class="mt-4 space-y-3 border-t border-gray-100 pt-4">
                            <table class="fin-table"><thead><tr><th>Version</th><th>Effective</th><th>Status</th><th class="num">Acks</th><th></th></tr></thead><tbody>
                                @foreach ($p->versions->sortByDesc('id') as $pv)<tr><td>v{{ $pv->version }}</td><td>{{ hr_date($pv->effective_on) }}</td><td><x-hr.badge :status="['current' => 'active', 'scheduled' => 'scheduled', 'superseded' => 'superseded'][$pv->status] ?? 'draft'" :label="$pv->status" /></td><td class="num">{{ $pv->acks_count }}</td>
                                    <td>@if ($pv->status === 'draft')<form method="POST" action="{{ route('hr.policies.publish', $pv) }}" data-confirm="Publish v{{ $pv->version }}? The current version becomes history.">@csrf<x-hr.btn size="sm">Publish</x-hr.btn></form>@endif</td></tr>@endforeach
                            </tbody></table>
                            <form method="POST" action="{{ route('hr.policies.versions.store', $p) }}" class="grid grid-cols-1 gap-3 rounded-lg bg-gray-50 p-3 sm:grid-cols-4">@csrf
                                <x-hr.field label="Version" name="version" required placeholder="2.0" /><x-hr.field label="Effective" name="effective_on" type="date" required :value="today()->toDateString()" />
                                <label class="flex items-center gap-2 self-end pb-2 text-sm sm:col-span-2"><input type="checkbox" name="requires_ack" value="1" checked class="rounded border-gray-300 text-indigo-600"> Staff must acknowledge</label>
                                <x-hr.field label="Policy text" name="body" type="textarea" required class="sm:col-span-4" />
                                <div class="sm:col-span-4"><x-hr.btn size="sm" variant="secondary">Save draft version</x-hr.btn></div>
                            </form>
                        </div>
                    @endif
                </x-hr.card>
            @empty
                <x-hr.card><x-hr.empty title="No policies yet" icon="shield" /></x-hr.card>
            @endforelse
        </div>
    @endif
    @if ($manage)
        <x-hr.modal name="policy" title="New policy">
            <form method="POST" action="{{ route('hr.policies.store') }}" class="space-y-4">@csrf
                <div class="grid grid-cols-2 gap-3"><x-hr.field label="Code" name="code" required placeholder="HR-POL-006" /><x-hr.field label="Category" name="category" placeholder="Conduct, Security…" /></div>
                <x-hr.field label="Title" name="title" required />
                <div class="flex justify-end"><x-hr.btn>Create</x-hr.btn></div></form>
        </x-hr.modal>
    @endif
</x-hr.layout>
