<x-dm.layout title="Budgets & spend" module="budgets">
    <x-dm.page-head no="07" title="Ads budgets & spend" subtitle="Marketing plans and approves its spend; Finance authorises every payment.">
        <x-dm.btn variant="secondary" icon="download" :href="route('dm.budgets.export', ['year' => $year])">Export</x-dm.btn>
        @if (dm_can('digital.budget'))<x-dm.btn variant="secondary" icon="receipt" type="button" x-data x-on:click="$dispatch('open-modal', 'bill')">Vendor bill</x-dm.btn><x-dm.btn icon="banknotes" type="button" x-data x-on:click="$dispatch('open-modal', 'request')">Request budget</x-dm.btn>@endif
    </x-dm.page-head>
    @php $planned = $plan->sum('planned'); $actual = $spend->whereIn('status', ['approved', 'reconciled'])->sum('amount'); $pending = $spend->where('status', 'recorded')->sum('amount'); @endphp
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <x-dm.kpi :label="'Planned '.$year" :value="dm_money($planned)" />
        <x-dm.kpi label="Approved spend" :value="dm_money($actual)" :hint="$planned > 0 ? round($actual / $planned * 100).'% of plan' : 'No plan yet'" :tone="$planned > 0 && $actual > $planned ? 'bad' : 'default'" />
        <x-dm.kpi label="Awaiting marketing approval" :value="dm_money($pending)" :tone="$pending ? 'warn' : 'default'" />
        <x-dm.kpi label="Requests with Finance" :value="$requests->where('status', 'sent')->count()" :hint="$financeConfigured ? 'Live Finance API' : 'Finance API key not set: local only'" />
    </div>
    <div class="mt-6"><x-dm.tabs :active="$tab" :tabs="['plan' => 'Budget plan', 'spend' => 'Spend tracking', 'requests' => 'Funding requests', 'bills' => 'Vendor bills', 'reconcile' => 'Reconciliation']" /></div>

    @if ($tab === 'plan')
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-dm.card title="Budget vs actual" :subtitle="$year" class="xl:col-span-2">
                <x-dm.chart type="bar" :labels="$months->keys()->all()" :datasets="[['label' => 'Planned', 'data' => $months->pluck('planned')->all(), 'color' => '#c7d2fe'], ['label' => 'Actual', 'data' => $months->pluck('actual')->all(), 'color' => '#4f46e5']]" />
            </x-dm.card>
            @if (dm_can('digital.spend'))
                <x-dm.card title="Add plan line">
                    <form method="POST" action="{{ route('dm.budgets.lines') }}" class="space-y-3">@csrf
                        <x-dm.field label="Campaign" name="campaign_id" required :options="$campaigns" blank="Choose…" />
                        <x-dm.field label="Channel" name="channel_id" :options="$channelOptions" blank="All channels" />
                        <div class="grid grid-cols-2 gap-3"><x-dm.field label="Month" name="month" type="month" required :value="today()->format('Y-m')" /><x-dm.field label="Amount (TZS)" name="planned" type="number" min="0" required /></div>
                        <x-dm.btn class="w-full">Save line</x-dm.btn>
                    </form>
                </x-dm.card>
            @endif
        </div>
        <x-dm.card title="Allocation by campaign" class="mt-6" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Campaign</th><th class="num">Planned</th><th class="num">Actual</th><th class="num">Remaining</th><th>Used</th></tr></thead><tbody>
            @forelse ($byCampaign as $row)@php $pct = $row['planned'] > 0 ? min(100, round($row['actual'] / $row['planned'] * 100)) : 0; @endphp
                <tr><td><a class="fin-link" href="{{ route('dm.campaigns.show', $row['c']) }}">{{ $row['c']->name }}</a></td><td class="num">{{ dm_money($row['planned']) }}</td><td class="num">{{ dm_money($row['actual']) }}</td><td class="num {{ $row['planned'] - $row['actual'] < 0 ? 'text-red-700' : '' }}">{{ dm_money($row['planned'] - $row['actual']) }}</td>
                    <td><div class="h-1.5 w-28 rounded-full bg-gray-100"><div class="h-1.5 rounded-full {{ $row['actual'] > $row['planned'] ? 'bg-red-500' : 'bg-indigo-500' }}" style="width: {{ $pct }}%"></div></div></td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No budget lines for {{ $year }}.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>

    @elseif ($tab === 'spend')
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <x-dm.card flush class="xl:col-span-2"><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Ref</th><th>Date</th><th>Campaign</th><th>Description</th><th class="num">Amount</th><th>Status</th></tr></thead><tbody>
                @forelse ($spend as $s)<tr><td>{{ $s->code }}</td><td>{{ dm_date($s->date) }}</td><td>{{ $s->campaign?->name ?? '—' }}<p class="text-xs text-gray-500">{{ $s->channel?->name }}</p></td><td>{{ $s->description }}@if ($s->reference)<p class="text-xs text-gray-500">Ref {{ $s->reference }}</p>@endif</td><td class="num">{{ dm_money($s->amount) }}</td>
                    <td><x-dm.badge :status="$s->status" :label="$s->status" />@if ($s->approver)<p class="text-xs text-gray-500">{{ $s->approver->name }}</p>@endif</td></tr>
                @empty<tr><td colspan="6" class="text-gray-500">No spend recorded.</td></tr>@endforelse
            </tbody></table></div></x-dm.card>
            @if (dm_can('digital.spend'))
                <x-dm.card title="Record spend" subtitle="Goes to the approval queue (marketing approval)">
                    <form method="POST" action="{{ route('dm.spend.store') }}" class="space-y-3">@csrf
                        <x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" :value="request('campaign')" /><x-dm.field label="Channel" name="channel_id" :options="$channelOptions" blank="—" />
                        <div class="grid grid-cols-2 gap-3"><x-dm.field label="Date" name="date" type="date" required :value="today()->toDateString()" /><x-dm.field label="Amount (TZS)" name="amount" type="number" min="1" required /></div>
                        <x-dm.field label="Description" name="description" required placeholder="Meta ads, 7–13 Nov" /><x-dm.field label="Platform receipt / invoice no." name="reference" />
                        <x-dm.btn class="w-full">Record spend</x-dm.btn>
                    </form>
                </x-dm.card>
            @endif
        </div>

    @elseif ($tab === 'requests')
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Ref</th><th>Title</th><th>Campaign</th><th class="num">Amount</th><th>Needed by</th><th>Status</th><th>Finance</th><th></th></tr></thead><tbody>
            @forelse ($requests as $r)<tr><td>{{ $r->code }}</td><td>{{ $r->title }}@if ($r->purpose)<p class="max-w-xs truncate text-xs text-gray-500">{{ $r->purpose }}</p>@endif</td><td>{{ $r->campaign?->name ?? '—' }}</td><td class="num">{{ dm_money($r->amount) }}</td><td>{{ dm_date($r->needed_by) }}</td>
                <td><x-dm.badge :status="$r->status" :label="$r->status" /></td><td class="text-xs">{{ $r->finance_number ?? '—' }}<p class="text-gray-500">{{ $r->message }}</p></td>
                <td class="whitespace-nowrap">@if (dm_can('digital.budget'))@if (in_array($r->status, ['draft', 'returned']))<form method="POST" action="{{ route('dm.requests.send', $r) }}">@csrf<x-dm.btn size="sm">Send to Finance</x-dm.btn></form>@elseif ($r->status === 'sent')<form method="POST" action="{{ route('dm.requests.refresh', $r) }}">@csrf<x-dm.btn size="sm" variant="secondary" icon="refresh">Check status</x-dm.btn></form>@endif @endif</td></tr>
            @empty<tr><td colspan="8" class="text-gray-500">No funding requests.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>

    @elseif ($tab === 'bills')
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Ref</th><th>Supplier</th><th>Campaign</th><th>Bill date</th><th class="num">Total</th><th>Status</th><th>Finance</th><th></th></tr></thead><tbody>
            @forelse ($bills as $b)<tr><td>{{ $b->code }}</td><td>{{ $b->supplier_name }}<p class="text-xs text-gray-500">{{ collect($b->lines)->pluck('description')->join(', ') }}</p></td><td>{{ $b->campaign?->name ?? '—' }}</td><td>{{ dm_date($b->bill_date) }}</td><td class="num">{{ dm_money($b->total) }}</td>
                <td><x-dm.badge :status="$b->status" :label="$b->status" /></td><td class="text-xs">{{ $b->finance_reference ?? '—' }}<p class="text-gray-500">{{ $b->message }}</p></td>
                <td>@if ($b->status === 'draft' && dm_can('digital.budget'))<form method="POST" action="{{ route('dm.bills.send', $b) }}" data-confirm="Send this bill to Finance for checking and payment?">@csrf<x-dm.btn size="sm">Send to Finance</x-dm.btn></form>@endif</td></tr>
            @empty<tr><td colspan="8" class="text-gray-500">No vendor bills.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>

    @else
        <x-dm.card title="Approved spend to reconcile" subtitle="Match each line with the Finance payment reference once paid" flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Ref</th><th>Date</th><th>Description</th><th class="num">Amount</th><th>Status</th><th>Reconcile</th></tr></thead><tbody>
            @forelse ($spend->whereIn('status', ['approved', 'reconciled']) as $s)<tr><td>{{ $s->code }}</td><td>{{ dm_date($s->date) }}</td><td>{{ $s->description }}</td><td class="num">{{ dm_money($s->amount) }}</td><td><x-dm.badge :status="$s->status" :label="$s->status" /></td>
                <td>@if ($s->status === 'approved' && dm_can('digital.spend'))<form method="POST" action="{{ route('dm.spend.reconcile', $s) }}" class="flex gap-1">@csrf<input name="reference" required placeholder="Finance payment ref" class="w-40 rounded border-gray-300 py-1 text-xs" aria-label="Finance reference"><x-dm.btn size="sm" variant="secondary">Match</x-dm.btn></form>@else<span class="text-xs text-gray-500">{{ $s->reconciled_reference }}</span>@endif</td></tr>
            @empty<tr><td colspan="6" class="text-gray-500">Nothing approved yet.</td></tr>@endforelse
        </tbody></table></div></x-dm.card>
    @endif

    @if (dm_can('digital.budget'))
        <x-dm.modal name="request" title="Request budget from Finance" :show="request('new') === 'request'">
            <form method="POST" action="{{ route('dm.requests.store') }}" class="space-y-4">@csrf
                <x-dm.field label="Title" name="title" required placeholder="Meta ads for January intake" />
                <div class="grid grid-cols-2 gap-3"><x-dm.field label="Amount (TZS)" name="amount" type="number" min="1" required /><x-dm.field label="Needed by" name="needed_by" type="date" /></div>
                <x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" />
                <x-dm.field label="Purpose" name="purpose" type="textarea" />
                <div class="flex justify-end gap-2"><x-dm.btn variant="secondary" name="after" value="draft">Save draft</x-dm.btn><x-dm.btn name="after" value="send">Send to Finance</x-dm.btn></div></form>
        </x-dm.modal>
        <x-dm.modal name="bill" title="Vendor bill" width="max-w-2xl">
            <form method="POST" action="{{ route('dm.bills.store') }}" class="space-y-4" x-data="{ rows: [{}, {}] }">@csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3"><x-dm.field label="Supplier" name="supplier_name" required placeholder="Ad agency / printer" class="sm:col-span-3" /><x-dm.field label="Bill date" name="bill_date" type="date" required :value="today()->toDateString()" /><x-dm.field label="Due date" name="due_date" type="date" /><x-dm.field label="Campaign" name="campaign_id" :options="$campaigns" blank="—" /></div>
                <template x-for="(row, i) in rows" :key="i"><div class="grid grid-cols-6 gap-2"><input :name="'lines[' + i + '][description]'" placeholder="Description" class="col-span-3 rounded-lg border-gray-300 text-sm" aria-label="Description"><input :name="'lines[' + i + '][quantity]'" type="number" step="0.01" min="0" value="1" class="rounded-lg border-gray-300 text-sm" aria-label="Quantity"><input :name="'lines[' + i + '][unit_cost]'" type="number" step="0.01" min="0" placeholder="Unit cost" class="col-span-2 rounded-lg border-gray-300 text-sm" aria-label="Unit cost"></div></template>
                <button type="button" class="fin-link text-sm" @click="rows.push({})">+ Add line</button>
                <div class="flex justify-end"><x-dm.btn>Save bill</x-dm.btn></div></form>
        </x-dm.modal>
    @endif
</x-dm.layout>
