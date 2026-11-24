<x-hr.layout title="Training" module="training">
    <x-hr.page-head no="14" title="Training & development" subtitle="Programs, enrolments, skills and certificates. Mandatory training is assigned by worker type.">
        @if ($manage)
            <x-hr.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'cert')">Certificate</x-hr.btn>
            <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'program')">Program</x-hr.btn>
        @endif
    </x-hr.page-head>
    @php $expiring = $certs->filter(fn ($c) => $c->expires_on && $c->expires_on->between(today(), today()->addDays(60))); @endphp
    @if ($expiring->isNotEmpty())<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ $expiring->count() }} certificate(s) expiring within 60 days. Assign renewal training.</div>@endif
    <x-hr.tabs :active="$tab" :tabs="['programs' => 'Programs & courses', 'enrollments' => 'Enrolments', 'skills' => 'Skills matrix', 'certificates' => 'Certificates']" />
    @if ($tab === 'programs')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($programs as $p)
                <x-hr.card>
                    <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">{{ $p->category }}</p>
                    <p class="mt-1 text-base font-semibold">{{ $p->title }}</p>
                    <p class="mt-1 text-xs text-gray-500"><x-hr.badge :status="$p->level === 'mandatory' ? 'high' : 'issued'" :label="ucfirst($p->level)" /> {{ $p->enrollments_count }} enrolled · {{ $p->done_count }} completed{{ $p->due_on ? ' · due '.hr_date($p->due_on) : '' }}</p>
                    @if ($manage)
                        <form method="POST" action="{{ route('hr.training.enroll', $p) }}" class="mt-3 flex gap-2">@csrf
                            <select name="staff_ids[]" multiple size="3" class="flex-1 rounded-lg border-gray-300 text-xs" aria-label="People to enrol">@foreach ($peopleOptions as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select>
                            <x-hr.btn size="sm" variant="secondary">Enrol</x-hr.btn></form>
                    @endif
                </x-hr.card>
            @empty
                <x-hr.card><x-hr.empty title="No programs" icon="book" /></x-hr.card>
            @endforelse
        </div>
    @elseif ($tab === 'enrollments')
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Program</th><th>Status</th><th>Completed</th><th class="num">Score</th>@if ($manage)<th></th>@endif</tr></thead><tbody>
            @forelse ($enrollments as $e)<tr><td>{{ $e->staff?->fullName() }}</td><td>{{ $e->program?->title }}</td><td><x-hr.badge :status="$e->status === 'completed' ? 'approved' : 'pending'" :label="str_replace('_', ' ', $e->status)" /></td><td>{{ hr_date($e->completed_on) }}</td><td class="num">{{ $e->score ?? '—' }}</td>
                @if ($manage)<td><form method="POST" action="{{ route('hr.training.complete', $e) }}" class="flex gap-1">@csrf<select name="status" class="rounded border-gray-300 py-0.5 text-xs" aria-label="Status">@foreach (['enrolled', 'in_progress', 'completed', 'dropped'] as $s)<option value="{{ $s }}" @selected($e->status === $s)>{{ str_replace('_', ' ', $s) }}</option>@endforeach</select><input name="score" type="number" min="0" max="100" value="{{ $e->score }}" class="w-16 rounded border-gray-300 py-0.5 text-xs" aria-label="Score"><x-hr.btn size="sm" variant="secondary">Save</x-hr.btn></form></td>@endif</tr>@empty<tr><td colspan="6" class="text-gray-500">No enrolments.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @elseif ($tab === 'skills')
        <x-hr.card flush>
            @php $matrix = $skills->groupBy(fn ($s) => $s->staff?->fullName()); $names = $skills->pluck('skill')->unique()->sort()->values(); @endphp
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th>@foreach ($names as $n)<th class="text-center">{{ $n }}</th>@endforeach</tr></thead><tbody>
                @forelse ($matrix as $person => $rows)<tr><td>{{ $person }}</td>@foreach ($names as $n)@php $lvl = $rows->firstWhere('skill', $n)?->level; @endphp<td class="text-center">{{ $lvl ? $lvl.'/5' : '—' }}</td>@endforeach</tr>@empty<tr><td class="text-gray-500">No skills recorded.</td></tr>@endforelse
            </tbody></table></div>
            @if ($manage)
                <form method="POST" action="{{ route('hr.training.skills.store') }}" class="grid grid-cols-1 gap-3 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">@csrf
                    <x-hr.field label="Person" name="staff_id" required :options="$peopleOptions" /><x-hr.field label="Skill" name="skill" required /><x-hr.field label="Level 1-5" name="level" type="number" step="1" min="1" max="5" required /><x-hr.btn variant="secondary">Save skill</x-hr.btn></form>
            @endif
        </x-hr.card>
    @else
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Person</th><th>Certificate</th><th>Issuer</th><th>Issued</th><th>Expires</th></tr></thead><tbody>
            @forelse ($certs as $c)<tr><td>{{ $c->staff?->fullName() }}</td><td>{{ $c->name }}</td><td>{{ $c->issuer ?? '—' }}</td><td>{{ hr_date($c->issued_on) }}</td><td class="{{ $c->expires_on && $c->expires_on->lt(today()->addDays(60)) ? 'font-medium text-red-700' : '' }}">{{ hr_date($c->expires_on) }}</td></tr>@empty<tr><td colspan="5" class="text-gray-500">No certificates.</td></tr>@endforelse
        </tbody></table></div></x-hr.card>
    @endif
    @if ($manage)
        <x-hr.modal name="program" title="Create program">
            <form method="POST" action="{{ route('hr.training.programs.store') }}" class="space-y-4">@csrf
                <x-hr.field label="Title" name="title" required />
                <div class="grid grid-cols-2 gap-3"><x-hr.field label="Category" name="category" required placeholder="Security, People ops…" /><x-hr.field label="Level" name="level" :options="['mandatory' => 'Mandatory', 'recommended' => 'Recommended', 'optional' => 'Optional']" />
                    <x-hr.field label="Due" name="due_on" type="date" /><x-hr.field label="Provider" name="provider" /></div>
                <div><span class="mb-1 block text-sm font-medium text-gray-700">Mandatory for (auto-enrol)</span><div class="flex flex-wrap gap-3">@foreach (config('hr.worker_types') as $k => $v)<label class="flex items-center gap-1 text-sm"><input type="checkbox" name="mandatory_for[]" value="{{ $k }}" class="rounded border-gray-300 text-indigo-600">{{ $v }}</label>@endforeach</div></div>
                <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
        </x-hr.modal>
        <x-hr.modal name="cert" title="Upload certificate">
            <form method="POST" action="{{ route('hr.training.certificates.store') }}" enctype="multipart/form-data" class="space-y-4">@csrf
                <x-hr.field label="Person" name="staff_id" required :options="$peopleOptions" /><x-hr.field label="Certificate" name="name" required /><x-hr.field label="Issuer" name="issuer" />
                <div class="grid grid-cols-2 gap-3"><x-hr.field label="Issued" name="issued_on" type="date" /><x-hr.field label="Expires" name="expires_on" type="date" /></div>
                <x-hr.field label="File" name="file" type="file" />
                <div class="flex justify-end"><x-hr.btn>Save</x-hr.btn></div></form>
        </x-hr.modal>
    @endif
</x-hr.layout>
