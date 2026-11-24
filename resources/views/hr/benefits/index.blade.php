<x-hr.layout title="Benefits" module="benefits">
    <x-hr.page-head no="12" title="Benefits management" subtitle="Plans and eligibility by worker type. Statutory rates and legal entitlements must be confirmed before go-live.">
        @if (hr_can('hr.benefits'))<x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'plan')">Plan</x-hr.btn>@endif
    </x-hr.page-head>
    <x-hr.tabs :active="$tab" :tabs="['plans' => 'Benefit plans', 'matrix' => 'Eligibility rules', 'enrollments' => hr_can('hr.benefits') ? 'Enrolments' : 'My benefits']" />
    @if ($tab === 'plans')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($plans as $p)
                <x-hr.card :title="$p->name" :subtitle="ucfirst($p->category).($p->provider ? ' · '.$p->provider : '')">
                    <p class="text-sm">Employer {{ hr_money($p->employer_contribution) }} · employee {{ hr_money($p->employee_contribution) }} / month</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $p->enrollments_count }} enrolled · {{ $p->worker_types ? collect($p->worker_types)->map(fn ($w) => config('hr.worker_types.'.$w))->join(', ') : 'All worker types' }}</p>
                    @if (hr_can('hr.benefits'))
                        <form method="POST" action="{{ route('hr.benefits.enroll', $p) }}" class="mt-3 flex gap-2">@csrf
                            <select name="staff_id" required class="flex-1 rounded-lg border-gray-300 text-xs" aria-label="Person"><option value="">Enrol person…</option>@foreach ($peopleOptions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                            <input type="hidden" name="starts_on" value="{{ today()->toDateString() }}"><x-hr.btn size="sm" variant="secondary">Enrol</x-hr.btn></form>
                    @endif
                </x-hr.card>
            @empty
                <x-hr.card><x-hr.empty title="No benefit plans" icon="shield" /></x-hr.card>
            @endforelse
        </div>
    @elseif ($tab === 'matrix')
        <x-hr.card title="Eligibility matrix" subtitle="Enrolment is refused for worker types not listed on a plan." flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Benefit</th>@foreach (config('hr.worker_types') as $w)<th class="text-center">{{ $w }}</th>@endforeach</tr></thead><tbody>
                @foreach ($plans as $p)<tr><td>{{ $p->name }}</td>@foreach (array_keys(config('hr.worker_types')) as $k)<td class="text-center">@if (! $p->worker_types || in_array($k, $p->worker_types))<x-hr.icon name="tick" class="mx-auto h-4 w-4 text-emerald-600" />@else<span class="text-gray-300">—</span>@endif</td>@endforeach</tr>@endforeach
            </tbody></table></div>
        </x-hr.card>
    @else
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Plan</th><th>From</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse ($enrollments as $e)<tr><td>{{ $e->staff?->fullName() }}</td><td>{{ $e->plan?->name }}</td><td>{{ hr_date($e->starts_on) }}</td><td><x-hr.badge :status="$e->status === 'active' ? 'active' : 'closed'" :label="$e->status" /></td>
                <td>@if ($e->status === 'active' && hr_can('hr.benefits'))<form method="POST" action="{{ route('hr.benefits.end', $e) }}" data-confirm="End this enrolment?">@csrf<button class="text-xs text-gray-500 hover:text-red-600">End</button></form>@endif</td></tr>@empty<tr><td colspan="5" class="text-gray-500">No enrolments.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @endif
    <x-hr.modal name="plan" title="Benefit plan">
        <form method="POST" action="{{ route('hr.benefits.plans.store') }}" class="space-y-4">@csrf
            <x-hr.field label="Name" name="name" required />
            <div class="grid grid-cols-2 gap-3"><x-hr.field label="Category" name="category" :options="['health' => 'Health', 'pension' => 'Pension', 'leave' => 'Leave', 'training' => 'Training', 'transport' => 'Transport', 'meals' => 'Meals', 'other' => 'Other']" /><x-hr.field label="Provider" name="provider" />
                <x-hr.field label="Employer / month" name="employer_contribution" type="number" min="0" /><x-hr.field label="Employee / month" name="employee_contribution" type="number" min="0" /></div>
            <div><span class="mb-1 block text-sm font-medium text-gray-700">Eligible worker types (none = all)</span><div class="flex flex-wrap gap-3">@foreach (config('hr.worker_types') as $k => $v)<label class="flex items-center gap-1 text-sm"><input type="checkbox" name="worker_types[]" value="{{ $k }}" class="rounded border-gray-300 text-indigo-600">{{ $v }}</label>@endforeach</div></div>
            <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
    </x-hr.modal>
</x-hr.layout>
