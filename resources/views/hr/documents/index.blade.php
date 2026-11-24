<x-hr.layout title="Contracts & documents" module="documents">
    <x-hr.page-head no="07" title="Contracts & documents" subtitle="Contract register and document library with versions, expiry alerts and access logs. Nothing is hard-deleted.">
        <x-hr.btn variant="secondary" icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'contract')">Create contract</x-hr.btn>
        <x-hr.btn icon="upload" type="button" x-data x-on:click="$dispatch('open-modal', 'upload')">Upload</x-hr.btn>
    </x-hr.page-head>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <x-hr.kpi label="Active contracts" :value="$stats['active']" hint="All types" />
        <x-hr.kpi label="Expiring in 30 days" :value="$stats['expiring']" hint="Review required" :tone="$stats['expiring'] ? 'bad' : 'default'" :href="route('hr.documents.index', ['tab' => 'expiry'])" />
        <x-hr.kpi label="Pending signature" :value="$stats['signature']" hint="Awaiting action" :href="route('hr.documents.index', ['tab' => 'signatures'])" />
    </div>
    <div class="mt-6"><x-hr.tabs :active="$tab" :tabs="['register' => 'Contract register', 'library' => 'Document library', 'expiry' => 'Expiry alerts', 'signatures' => 'Signatures', 'archive' => 'Archive']" /></div>
    @if (in_array($tab, ['register', 'expiry', 'signatures']))
        <x-hr.card flush>
            @if ($contracts->isEmpty())
                <x-hr.empty title="No contracts here" icon="document" />
            @else
                <div class="fin-scroll"><table class="fin-table">
                    <thead><tr><th>Contract</th><th>Person</th><th>Type</th><th>Start</th><th>End</th><th>Signature</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($contracts as $c)
                        <tr>
                            <td>{{ $c->contract_number }} <span class="text-xs text-gray-500">v{{ $c->version }}</span></td>
                            <td>@if ($c->staff)<a class="fin-link" href="{{ route('hr.people.show', $c->staff) }}">{{ $c->staff->fullName() }}</a>@endif</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $c->contract_type)) }}</td><td>{{ hr_date($c->start_date) }}</td>
                            <td class="{{ $c->end_date && $c->end_date->lt(today()->addDays(30)) && $c->status === 'active' ? 'font-medium text-red-700' : '' }}">{{ hr_date($c->end_date) }}</td>
                            <td><x-hr.badge :status="$c->signature_status === 'signed' ? 'approved' : ($c->signature_status === 'requested' ? 'pending' : 'draft')" :label="str_replace('_', ' ', $c->signature_status)" /></td>
                            <td><x-hr.badge :status="$c->status === 'active' ? 'active' : 'closed'" :label="$c->status" /></td>
                            <td class="text-right">
                                @if ($c->status === 'active')
                                    <div class="flex justify-end gap-2" x-data>
                                        <form method="POST" action="{{ route('hr.contracts.signature', $c) }}">@csrf<select name="status" onchange="this.form.submit()" class="rounded border-gray-300 py-1 text-xs" aria-label="Signature"><option value="">Signature…</option><option value="requested">Requested</option><option value="signed">Signed</option><option value="declined">Declined</option></select></form>
                                        <button type="button" class="fin-link text-xs" x-on:click="$dispatch('open-modal', 'renew-{{ $c->id }}')">Renew</button>
                                    </div>
                                    <x-hr.modal name="renew-{{ $c->id }}" title="Renew {{ $c->contract_number }}">
                                        <form method="POST" action="{{ route('hr.contracts.renew', $c) }}" class="space-y-4 text-left">@csrf
                                            <x-hr.field label="New start" name="start_date" type="date" required :value="$c->end_date?->copy()->addDay()->toDateString() ?? today()->toDateString()" />
                                            <x-hr.field label="New end" name="end_date" type="date" />
                                            <div class="flex justify-end"><x-hr.btn>Create v{{ $c->version + 1 }}</x-hr.btn></div></form>
                                    </x-hr.modal>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $contracts->links() }}</div>
            @endif
        </x-hr.card>
    @else
        <x-hr.card flush>
            <form method="GET" class="fin-filter border-b border-gray-100 p-4"><input type="hidden" name="tab" value="{{ $tab }}">
                <input name="q" value="{{ request('q') }}" placeholder="Title or DOC id" class="rounded-lg border-gray-300 text-sm" aria-label="Search">
                <select name="category" class="rounded-lg border-gray-300 text-sm" aria-label="Category"><option value="">All categories</option>@foreach (['contract', 'id', 'certificate', 'policy_ack', 'letter', 'other'] as $c)<option value="{{ $c }}" @selected(request('category') === $c)>{{ str_replace('_', ' ', $c) }}</option>@endforeach</select>
                <x-hr.btn variant="secondary" icon="filter">Filter</x-hr.btn></form>
            @if ($docs->isEmpty())
                <x-hr.empty title="No documents" icon="document" />
            @else
                <div class="fin-scroll"><table class="fin-table">
                    <thead><tr><th>Doc ID</th><th>Document</th><th>Person</th><th>Version</th><th>Expiry</th><th>Access</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($docs as $d)
                        <tr>
                            <td class="text-gray-500">{{ $d->code }}</td><td>{{ $d->title }}<span class="block text-xs text-gray-500">{{ str_replace('_', ' ', $d->category) }} · by {{ $d->uploader?->name }}</span></td>
                            <td>{{ $d->staff?->fullName() ?? '—' }}</td><td>v{{ $d->version }}</td>
                            <td class="{{ $d->expires_on && $d->expires_on->lt(today()->addDays(30)) ? 'text-red-700' : '' }}">{{ hr_date($d->expires_on) }}</td>
                            <td>@if ($d->confidential)<x-hr.badge status="high" label="Restricted" />@else<span class="text-xs text-gray-500">HR + owner</span>@endif</td>
                            <td class="text-right">
                                <div class="flex justify-end gap-3" x-data>
                                    @if ($d->path)<a class="fin-link text-xs" href="{{ route('hr.documents.download', $d) }}">Download</a>@endif
                                    @if ($d->status === 'active')
                                        <button type="button" class="fin-link text-xs" x-on:click="$dispatch('open-modal', 'ver-{{ $d->id }}')">New version</button>
                                        <form method="POST" action="{{ route('hr.documents.archive', $d) }}" data-confirm="Archive this document?">@csrf<button class="text-xs text-gray-500 hover:text-gray-800">Archive</button></form>
                                    @endif
                                </div>
                                <x-hr.modal name="ver-{{ $d->id }}" title="New version of {{ $d->code }}">
                                    <form method="POST" action="{{ route('hr.documents.version', $d) }}" enctype="multipart/form-data" class="space-y-4 text-left">@csrf
                                        <x-hr.field label="File" name="file" type="file" required /><x-hr.field label="Expires" name="expires_on" type="date" />
                                        <div class="flex justify-end"><x-hr.btn>Upload v{{ $d->version + 1 }}</x-hr.btn></div></form>
                                </x-hr.modal>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <div class="border-t border-gray-100 px-5 py-3">{{ $docs->links() }}</div>
            @endif
        </x-hr.card>
    @endif
    <x-hr.modal name="upload" title="Upload document">
        <form method="POST" action="{{ route('hr.documents.store') }}" enctype="multipart/form-data" class="space-y-4">@csrf
            <x-hr.field label="Title" name="title" required />
            <div class="grid grid-cols-2 gap-3">
                <x-hr.field label="Category" name="category" required :options="['contract' => 'Contract', 'id' => 'ID document', 'certificate' => 'Certificate', 'policy_ack' => 'Policy acknowledgment', 'letter' => 'Letter', 'other' => 'Other']" />
                <x-hr.field label="Expires on" name="expires_on" type="date" />
            </div>
            <x-hr.field label="Person" name="staff_id" :options="$peopleOptions" blank="Not linked to a person" />
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confidential" value="1" class="rounded border-gray-300 text-indigo-600"> Restricted (HR document permission only)</label>
            <x-hr.field label="File (PDF, image, DOCX, 5 MB)" name="file" type="file" required />
            <div class="flex justify-end"><x-hr.btn icon="upload">Upload</x-hr.btn></div>
        </form>
    </x-hr.modal>
    <x-hr.modal name="contract" title="Create contract" width="max-w-xl">
        <form method="POST" action="{{ route('hr.contracts.store') }}" class="grid grid-cols-2 gap-3">@csrf
            <x-hr.field label="Person" name="finance_staff_id" required :options="$peopleOptions" blank="Choose…" class="col-span-2" />
            <x-hr.field label="Type" name="contract_type" required :options="['permanent' => 'Permanent', 'fixed_term' => 'Fixed term', 'consultancy' => 'Consultancy', 'internship' => 'Internship', 'volunteer' => 'Volunteer letter']" />
            <x-hr.field label="Position" name="finance_position_id" :options="$positions" blank="—" />
            <x-hr.field label="Start" name="start_date" type="date" required :value="today()->toDateString()" />
            <x-hr.field label="End" name="end_date" type="date" />
            <x-hr.field label="Probation ends" name="probation_end_date" type="date" />
            <x-hr.field label="Leave days / year" name="leave_entitlement_days" type="number" step="1" min="0" />
            @if (hr_can('hr.salary.view'))<x-hr.field label="Basic salary" name="basic_salary" type="number" min="0" />@endif
            <div class="col-span-2 flex justify-end"><x-hr.btn>Create</x-hr.btn></div>
        </form>
    </x-hr.modal>
</x-hr.layout>
