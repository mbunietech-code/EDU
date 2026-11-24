<x-hr.layout :title="$a->name" module="recruitment" :crumbs="[$a->code => null]">
    <x-hr.page-head :title="$a->name" :subtitle="$a->code.' · '.$a->vacancy->title.' ('.$a->vacancy->code.')'">
        <x-hr.badge :status="$a->stage === 'hired' ? 'approved' : ($a->stage === 'rejected' ? 'rejected' : 'pending')" :label="$stages[$a->stage]" />
        @if ($a->staff_id)<x-hr.btn variant="secondary" :href="route('hr.people.show', $a->staff_id)">Open person record</x-hr.btn>@endif
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-hr.card title="Details">
                <dl class="fin-dl"><div><dt>Email</dt><dd>{{ $a->email ?? '—' }}</dd></div><div><dt>Phone</dt><dd>{{ $a->phone ?? '—' }}</dd></div><div><dt>Source</dt><dd>{{ $a->source ?? '—' }}</dd></div><div><dt>Data kept until</dt><dd>{{ hr_date($a->retain_until) }} (retention policy)</dd></div>
                    @if ($a->notes)<div class="sm:col-span-2"><dt>Notes & decisions</dt><dd class="whitespace-pre-line">{{ $a->notes }}</dd></div>@endif</dl>
            </x-hr.card>
            <x-hr.card title="Interviews" flush>
                @forelse ($a->interviews as $i)
                    <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0">
                        <p class="font-medium">{{ $i->scheduled_at->format('D d M Y H:i') }} · {{ str_replace('_', ' ', $i->mode) }} · {{ $i->panel }}</p>
                        @if ($i->outcome)<p class="text-xs text-gray-500">Outcome: {{ $i->outcome }} {{ $i->notes }}</p>@elseif ($a->stage !== 'hired')
                            <form method="POST" action="{{ route('hr.recruitment.interviews.outcome', $i) }}" class="mt-2 flex flex-wrap gap-2">@csrf
                                <select name="outcome" class="rounded-lg border-gray-300 text-xs" aria-label="Outcome"><option value="passed">Passed</option><option value="failed">Failed</option><option value="no_show">No show</option></select>
                                <input name="notes" placeholder="Notes" class="flex-1 rounded-lg border-gray-300 text-xs"><x-hr.btn size="sm" variant="secondary">Record</x-hr.btn></form>
                        @endif
                    </div>
                @empty
                    <p class="px-5 py-4 text-sm text-gray-500">No interviews yet.</p>
                @endforelse
            </x-hr.card>
        </div>
        <div class="space-y-6">
            @if (! in_array($a->stage, ['hired']))
                <x-hr.card title="Move stage">
                    <form method="POST" action="{{ route('hr.recruitment.applicants.move', $a) }}" class="space-y-3">@csrf
                        <x-hr.field label="Stage" name="stage" :options="['applied' => 'Applied', 'screening' => 'Screening', 'interview' => 'Interview', 'offer' => 'Offer', 'rejected' => 'Rejected']" :value="$a->stage" />
                        <x-hr.field label="Decision note (audited)" name="note" />
                        <x-hr.btn variant="secondary" class="w-full">Move</x-hr.btn></form>
                </x-hr.card>
                <x-hr.card title="Schedule interview">
                    <form method="POST" action="{{ route('hr.recruitment.applicants.interview', $a) }}" class="space-y-3">@csrf
                        <x-hr.field label="When" name="scheduled_at" type="datetime-local" required />
                        <x-hr.field label="Mode" name="mode" :options="['in_person' => 'In person', 'video' => 'Video', 'phone' => 'Phone']" />
                        <x-hr.field label="Panel" name="panel" />
                        <x-hr.btn variant="secondary" class="w-full">Schedule</x-hr.btn></form>
                </x-hr.card>
                <x-hr.card title="Offer">
                    @if ($a->offer_status === 'sent')
                        <p class="text-sm">Offer sent: {{ hr_money($a->offer_salary) }} from {{ hr_date($a->offer_start_date) }}.</p>
                        <form method="POST" action="{{ route('hr.recruitment.applicants.accept', $a) }}" class="mt-3" data-confirm="Mark the offer accepted? A person record and onboarding are created.">@csrf<x-hr.btn variant="success" class="w-full" icon="tick">Offer accepted: hire</x-hr.btn></form>
                    @else
                        <form method="POST" action="{{ route('hr.recruitment.applicants.offer', $a) }}" class="space-y-3">@csrf
                            <x-hr.field label="Salary / fee (TZS)" name="offer_salary" type="number" min="0" required />
                            <x-hr.field label="Start date" name="offer_start_date" type="date" required />
                            <x-hr.btn class="w-full">Record offer sent</x-hr.btn></form>
                    @endif
                </x-hr.card>
            @endif
        </div>
    </div>
</x-hr.layout>
