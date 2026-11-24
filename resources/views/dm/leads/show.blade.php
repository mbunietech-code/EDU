<x-dm.layout :title="$lead->name" module="leads" :crumbs="[$lead->code => null]">
    @php $stages = config('digital.lead_stages'); @endphp
    <x-dm.page-head :title="$lead->name" :subtitle="$lead->code.' · '.($lead->interest ?? 'No interest noted').' · added '.$lead->created_at->format('d M Y')">
        <x-dm.badge :status="$lead->stage" :label="$stages[$lead->stage]" />
    </x-dm.page-head>
    <div class="mb-6 flex flex-wrap gap-1">
        @foreach ($stages as $k => $l)<span class="flex-1 rounded px-2 py-1.5 text-center text-xs font-medium {{ $k === $lead->stage ? 'bg-indigo-600 text-white' : (array_search($k, array_keys($stages)) < array_search($lead->stage, array_keys($stages)) && $lead->stage !== 'lost' ? 'bg-indigo-100 text-indigo-800' : 'bg-gray-100 text-gray-500') }}">{{ $l }}</span>@endforeach
    </div>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-dm.card title="Log a follow-up">
                <form method="POST" action="{{ route('dm.leads.follow', $lead) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4">@csrf
                    <x-dm.field label="Type" name="kind" :options="['call' => 'Call', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'meeting' => 'Meeting', 'note' => 'Note']" />
                    <x-dm.field label="What happened" name="body" required class="sm:col-span-2" />
                    <x-dm.field label="Next follow-up" name="next_follow_up_on" type="date" />
                    <div class="sm:col-span-4"><x-dm.btn size="sm">Save</x-dm.btn></div>
                </form>
            </x-dm.card>
            <x-dm.card title="Activity" flush>
                @forelse ($lead->activities->sortByDesc('id') as $a)
                    <div class="flex gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0"><span class="mt-0.5 rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium uppercase text-gray-600">{{ $a->kind }}</span><span class="flex-1">{{ $a->body }}<span class="block text-xs text-gray-500">{{ $a->user?->name }} · {{ $a->created_at?->format('d M Y H:i') }}</span></span></div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No activity yet.</p>
                @endforelse
            </x-dm.card>
        </div>
        <div class="space-y-6">
            <x-dm.card title="Contact">
                <dl class="fin-dl text-sm">
                    <dt>Phone</dt><dd>{{ $lead->phone ?? '—' }}</dd><dt>Email</dt><dd class="break-all">{{ $lead->email ?? '—' }}</dd>
                    <dt>Source</dt><dd>{{ $lead->source_label ?? '—' }}{{ $lead->channel ? ' · '.$lead->channel->name : '' }}</dd><dt>Campaign</dt><dd>{{ $lead->campaign?->name ?? '—' }}</dd>
                    <dt>Value</dt><dd>{{ $lead->value ? dm_money($lead->value) : '—' }}</dd><dt>Follow up</dt><dd>{{ dm_date($lead->next_follow_up_on) }}</dd>
                </dl>
            </x-dm.card>
            <x-dm.card title="Stage">
                <form method="POST" action="{{ route('dm.leads.stage', $lead) }}" class="space-y-3">@csrf
                    <x-dm.field label="Move to" name="stage" :options="$stages" :value="$lead->stage" />
                    <x-dm.field label="Note (required for Lost)" name="note" />
                    <x-dm.field label="Value if converted (TZS)" name="value" type="number" min="0" :value="$lead->value" />
                    <x-dm.btn variant="secondary" class="w-full">Update stage</x-dm.btn>
                </form>
                @if ($lead->lost_reason)<p class="mt-3 text-xs text-gray-600">Lost: {{ $lead->lost_reason }}</p>@endif
            </x-dm.card>
            <x-dm.card title="Owner">
                <form method="POST" action="{{ route('dm.leads.assign', $lead) }}" class="flex gap-2">@csrf<select name="assigned_to" class="flex-1 rounded-lg border-gray-300 text-sm" aria-label="Owner"><option value="">Unassigned</option>@foreach ($team as $id => $n)<option value="{{ $id }}" @selected($lead->assigned_to == $id)>{{ $n }}</option>@endforeach</select><x-dm.btn size="sm" variant="secondary">Save</x-dm.btn></form>
            </x-dm.card>
            <x-dm.card title="Consent & retention">
                <p class="text-sm">Consent recorded {{ $lead->consent_at?->format('d M Y H:i') ?? '—' }}{{ $lead->consent_source ? ' · '.$lead->consent_source : '' }}</p>
                <p class="mt-1 text-sm {{ $lead->retain_until && $lead->retain_until->isPast() ? 'font-medium text-red-700' : '' }}">Keep personal data until {{ dm_date($lead->retain_until) }}</p>
                @if (dm_can('digital.leads.export'))
                    <form method="POST" action="{{ route('dm.leads.anonymise', $lead) }}" class="mt-3" data-confirm="Remove this person's name, phone, email and notes? This cannot be undone.">@csrf<x-dm.btn size="sm" variant="danger">Anonymise</x-dm.btn></form>
                @endif
            </x-dm.card>
        </div>
    </div>
</x-dm.layout>
