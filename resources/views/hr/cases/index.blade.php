<x-hr.layout title="People relations" module="cases">
    <x-hr.page-head no="15" title="People relations & discipline" subtitle="Confidential investigations and case resolution.">
        <x-hr.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'case')">Open case</x-hr.btn>
    </x-hr.page-head>
    <div class="mb-4 flex items-start gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700"><x-hr.icon name="lock" class="mt-0.5 h-4 w-4 text-gray-500" /><span><strong>Restricted access, case owners only.</strong> No personal case details in general search, exports or notifications. Case text is encrypted at rest and every view is audited.</span></div>
    <x-hr.card flush>
        @if ($cases->isEmpty())<x-hr.empty title="No cases you can see" icon="scale" />@else
            <div class="fin-scroll"><table class="fin-table"><thead><tr><th>Case ID</th><th>Category</th><th>Priority</th><th>Owner</th><th>Due</th><th>Status</th></tr></thead><tbody>
                @foreach ($cases as $c)<tr><td><a class="fin-link" href="{{ route('hr.cases.show', $c) }}">{{ $c->code }}</a></td><td>{{ ucfirst($c->category) }}</td><td><x-hr.badge :status="$c->priority === 'high' ? 'high' : ($c->priority === 'medium' ? 'pending' : 'draft')" :label="ucfirst($c->priority)" /></td><td>{{ $c->owner?->name }}</td><td>{{ hr_date($c->due_on) }}</td><td><x-hr.badge :status="$c->status === 'closed' ? 'closed' : 'issued'" :label="$c->status" /></td></tr>@endforeach
            </tbody></table></div>
        @endif
    </x-hr.card>
    <x-hr.modal name="case" title="Open confidential case">
        <form method="POST" action="{{ route('hr.cases.store') }}" class="space-y-4">@csrf
            <div class="grid grid-cols-2 gap-3"><x-hr.field label="Category" name="category" :options="['grievance' => 'Grievance', 'discipline' => 'Discipline', 'welfare' => 'Employee welfare']" /><x-hr.field label="Priority" name="priority" :options="['low' => 'Low', 'medium' => 'Medium', 'high' => 'High']" value="medium" /></div>
            <x-hr.field label="Person concerned" name="subject_staff_id" :options="$peopleOptions" blank="Not specified" />
            <x-hr.field label="Case owner" name="owner_user_id" :options="$officers" :value="auth()->id()" />
            <x-hr.field label="Due" name="due_on" type="date" />
            <x-hr.field label="Summary (encrypted)" name="summary" type="textarea" required />
            <div class="flex justify-end"><x-hr.btn>Open case</x-hr.btn></div></form>
    </x-hr.modal>
</x-hr.layout>
