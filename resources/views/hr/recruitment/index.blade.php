<x-hr.layout title="Recruitment" module="recruitment">
    <x-hr.page-head no="05" title="Recruitment pipeline" :subtitle="'Track candidates from application to offer · '.$vacancies->where('status', 'open')->count().' open vacancies'">
        <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'vacancy')">Vacancy</x-hr.btn>
    </x-hr.page-head>
    <x-hr.tabs :active="$tab" :tabs="['pipeline' => 'Hiring pipeline', 'vacancies' => 'Vacancies', 'applicants' => 'Applicants', 'interviews' => 'Interviews', 'offers' => 'Offers']" />
    @if ($tab === 'pipeline')
        <form method="GET" class="fin-filter"><select name="vacancy" onchange="this.form.submit()" class="rounded-lg border-gray-300 text-sm" aria-label="Vacancy"><option value="">All vacancies</option>@foreach ($vacancies as $v)<option value="{{ $v->id }}" @selected($vacancyId === $v->id)>{{ $v->code }} · {{ $v->title }}</option>@endforeach</select></form>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-5">
            @foreach (['applied', 'screening', 'interview', 'offer', 'hired'] as $s)
                @php $col = $applicants->where('stage', $s); @endphp
                <div class="rounded-xl border border-gray-200 bg-gray-50/60">
                    <p class="flex items-center justify-between border-b border-gray-200 px-4 py-3 text-sm font-semibold">{{ $stages[$s] }} <span class="rounded-full bg-white px-2 text-xs text-gray-600 ring-1 ring-gray-200">{{ $col->count() }}</span></p>
                    <div class="space-y-2 p-3">
                        @forelse ($col as $a)
                            <a href="{{ route('hr.recruitment.applicants.show', $a) }}" class="block rounded-lg border border-gray-200 bg-white p-3 hover:border-indigo-300">
                                <p class="text-sm font-medium text-gray-900">{{ $a->name }}</p>
                                <p class="text-xs text-gray-500">{{ $a->vacancy?->title }} · updated {{ $a->updated_at->diffForHumans() }}</p>
                            </a>
                        @empty
                            <p class="py-4 text-center text-xs text-gray-400">Empty</p>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>
    @elseif ($tab === 'vacancies')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table">
                <thead><tr><th>Code</th><th>Vacancy</th><th>Department</th><th>Type</th><th class="num">Openings</th><th>Closes</th><th class="num">Applicants</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse ($vacancies as $v)
                    <tr>
                        <td class="text-gray-500">{{ $v->code }}</td><td>{{ $v->title }}</td><td>{{ $v->department?->name ?? '—' }}</td><td>{{ config('hr.worker_types.'.$v->worker_type) }}</td>
                        <td class="num">{{ $v->openings }}</td><td>{{ hr_date($v->closes_on) }}</td><td class="num">{{ $v->applicants_count }}</td>
                        <td><x-hr.badge :status="$v->status === 'open' ? 'active' : 'closed'" :label="$v->status" /></td>
                        <td class="text-right" x-data>
                            @if ($v->status === 'open')<button type="button" class="fin-link text-xs" x-on:click="$dispatch('open-modal', 'app-{{ $v->id }}')">Add applicant</button>@endif
                            <x-hr.modal name="app-{{ $v->id }}" title="Add applicant · {{ $v->title }}">
                                <form method="POST" action="{{ route('hr.recruitment.applicants.store', $v) }}" class="space-y-4 text-left">@csrf
                                    <x-hr.field label="Full name" name="name" required />
                                    <div class="grid grid-cols-2 gap-3"><x-hr.field label="Email" name="email" type="email" /><x-hr.field label="Phone" name="phone" /></div>
                                    <x-hr.field label="Source" name="source" placeholder="Website, referral, LinkedIn…" />
                                    <x-hr.field label="Notes" name="notes" type="textarea" />
                                    <div class="flex justify-end"><x-hr.btn>Add</x-hr.btn></div></form>
                            </x-hr.modal>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-gray-500">No vacancies yet.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </x-hr.card>
    @elseif ($tab === 'interviews')
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>When</th><th>Applicant</th><th>Vacancy</th><th>Mode</th><th>Panel</th><th>Outcome</th></tr></thead><tbody>
                @forelse ($interviews as $i)
                    <tr><td>{{ $i->scheduled_at->format('d M H:i') }}</td><td><a class="fin-link" href="{{ route('hr.recruitment.applicants.show', $i->applicant) }}">{{ $i->applicant->name }}</a></td><td>{{ $i->applicant->vacancy?->title }}</td><td>{{ str_replace('_', ' ', $i->mode) }}</td><td>{{ $i->panel }}</td><td>{{ $i->outcome ?? '—' }}</td></tr>
                @empty
                    <tr><td colspan="6" class="text-gray-500">No interviews scheduled.</td></tr>
                @endforelse
            </tbody></table></div>
        </x-hr.card>
    @else
        @php $rows = $tab === 'offers' ? $applicants->whereNotNull('offer_status') : $applicants; @endphp
        <x-hr.card flush>
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Code</th><th>Applicant</th><th>Vacancy</th><th>Source</th><th>Stage</th>@if ($tab === 'offers')<th>Offer</th><th>Start</th>@endif<th>Keep until</th></tr></thead><tbody>
                @forelse ($rows as $a)
                    <tr><td class="text-gray-500">{{ $a->code }}</td><td><a class="fin-link" href="{{ route('hr.recruitment.applicants.show', $a) }}">{{ $a->name }}</a></td><td>{{ $a->vacancy?->title }}</td><td>{{ $a->source ?? '—' }}</td>
                        <td><x-hr.badge :status="$a->stage === 'hired' ? 'approved' : ($a->stage === 'rejected' ? 'rejected' : 'pending')" :label="$stages[$a->stage]" /></td>
                        @if ($tab === 'offers')<td>{{ $a->offer_status }} · {{ hr_money($a->offer_salary) }}</td><td>{{ hr_date($a->offer_start_date) }}</td>@endif
                        <td class="text-xs text-gray-500">{{ hr_date($a->retain_until) }}</td></tr>
                @empty
                    <tr><td colspan="8" class="text-gray-500">Nothing here.</td></tr>
                @endforelse
            </tbody></table></div>
        </x-hr.card>
    @endif
    <x-hr.modal name="vacancy" title="Create vacancy" width="max-w-xl" :show="request()->boolean('new') || $errors->has('title')">
        <form method="POST" action="{{ route('hr.recruitment.vacancies.store') }}" class="grid grid-cols-2 gap-3">@csrf
            <x-hr.field label="Title" name="title" required class="col-span-2" />
            <x-hr.field label="Department" name="finance_department_id" :options="$departments" blank="—" />
            <x-hr.field label="Position" name="finance_position_id" :options="$positions" blank="—" />
            <x-hr.field label="Worker type" name="worker_type" required :options="config('hr.worker_types')" />
            <x-hr.field label="Openings" name="openings" type="number" step="1" min="1" value="1" required />
            <x-hr.field label="Closes on" name="closes_on" type="date" />
            <x-hr.field label="Hiring manager" name="hiring_manager_user_id" :options="$managers" blank="—" />
            <x-hr.field label="Description" name="description" type="textarea" class="col-span-2" />
            <div class="col-span-2 flex justify-end"><x-hr.btn>Create</x-hr.btn></div>
        </form>
    </x-hr.modal>
</x-hr.layout>
