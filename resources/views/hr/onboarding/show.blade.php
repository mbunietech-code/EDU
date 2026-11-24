<x-hr.layout title="Onboarding" module="onboarding" :crumbs="[$o->staff->fullName() => null]">
    <x-hr.page-head :title="'Onboarding · '.$o->staff->fullName()" :subtitle="$o->staff->workerTypeLabel().' · start '.hr_date($o->start_date).' · due '.hr_date($o->due_date)">
        <x-hr.badge :status="$o->status === 'completed' ? 'approved' : 'pending'" :label="str_replace('_', ' ', $o->status)" />
        @if ($o->status === 'in_progress')<form method="POST" action="{{ route('hr.onboarding.complete', $o) }}">@csrf<x-hr.btn icon="tick">Confirm completion</x-hr.btn></form>@endif
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-hr.card title="New joiner checklist" class="lg:col-span-2" flush>
            @foreach ($o->tasks as $t)
                <div class="flex flex-wrap items-center gap-3 border-b border-gray-100 px-5 py-3 last:border-0">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full {{ $t->status === 'completed' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-400' }}"><x-hr.icon name="tick" class="h-3.5 w-3.5" /></span>
                    <span class="min-w-0 flex-1 text-sm"><span class="font-medium">{{ $t->title }}</span>@if ($t->mandatory)<span class="ml-1 text-xs text-red-600">required</span>@endif<span class="block text-xs text-gray-500">{{ strtoupper($t->owner) }} · due {{ hr_date($t->due_on) }}{{ $t->completer ? ' · done by '.$t->completer->name : '' }}</span></span>
                    @if ($o->status === 'in_progress')
                        <form method="POST" action="{{ route('hr.onboarding.task', $t) }}">@csrf
                            <select name="status" onchange="this.form.submit()" class="rounded-lg border-gray-300 py-1 text-xs" aria-label="Status">@foreach (['pending' => 'Pending', 'in_progress' => 'In progress', 'completed' => 'Completed'] as $k => $v)<option value="{{ $k }}" @selected($t->status === $k)>{{ $v }}</option>@endforeach</select>
                        </form>
                    @endif
                </div>
            @endforeach
            @if ($o->status === 'in_progress')
                <form method="POST" action="{{ route('hr.onboarding.tasks.store', $o) }}" class="grid grid-cols-1 gap-2 border-t border-gray-100 p-5 sm:grid-cols-4 sm:items-end">@csrf
                    <x-hr.field label="Add task" name="title" required class="sm:col-span-2" />
                    <x-hr.field label="Owner" name="owner" :options="['hr' => 'HR', 'manager' => 'Manager', 'it' => 'IT', 'new_joiner' => 'New joiner']" />
                    <x-hr.btn variant="secondary" icon="plus">Add</x-hr.btn>
                    <input type="hidden" name="mandatory" value="0">
                </form>
            @endif
        </x-hr.card>
        <div class="space-y-6">
            <x-hr.card title="Probation">
                <p class="text-sm">Ends {{ hr_date($o->probation_end_date) }}</p>
                @if ($o->probation_outcome)<p class="mt-2 text-sm">Outcome: <strong>{{ str_replace('_', ' ', $o->probation_outcome) }}</strong></p><p class="text-xs text-gray-500">{{ $o->probation_notes }}</p>@endif
                @if ($o->probation_end_date && $o->probation_outcome !== 'confirmed')
                    <form method="POST" action="{{ route('hr.onboarding.probation', $o) }}" class="mt-4 space-y-3">@csrf
                        <x-hr.field label="Outcome" name="outcome" :options="['confirmed' => 'Confirm', 'extended' => 'Extend 3 months', 'not_confirmed' => 'Not confirmed']" />
                        <x-hr.field label="Review notes" name="notes" type="textarea" />
                        <x-hr.btn variant="secondary" class="w-full">Record review</x-hr.btn></form>
                @endif
            </x-hr.card>
            <x-hr.card title="Details"><dl class="space-y-2 text-sm"><div><dt class="text-xs text-gray-500">Template</dt><dd>{{ $o->template?->name ?? 'Default checklist' }}</dd></div><div><dt class="text-xs text-gray-500">Person</dt><dd><a class="fin-link" href="{{ route('hr.people.show', $o->staff) }}">{{ $o->staff->staff_number }}</a></dd></div></dl></x-hr.card>
        </div>
    </div>
</x-hr.layout>
