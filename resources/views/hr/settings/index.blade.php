<x-hr.layout title="HR settings" module="settings">
    <x-hr.page-head no="22" title="Settings & administration" subtitle="Roles, HR rules, master data, the Finance connection and the audit trail." />
    <x-hr.tabs :active="$tab" :tabs="['roles' => 'Roles & access', 'rules' => 'HR rules', 'master' => 'Master data', 'integrations' => 'Integrations', 'audit' => 'Audit log']" />

    @if ($tab === 'roles')
        <div class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-5">
            @foreach (config('hr.roles') as $k => $r)<div class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-sm font-semibold">{{ $r['label'] }}</p><p class="mt-1 text-xs text-gray-500">{{ $r['description'] }}</p></div>@endforeach
        </div>
        <form method="GET" class="fin-filter mb-4"><input type="hidden" name="tab" value="roles"><input name="q" value="{{ request('q') }}" placeholder="Name or email" class="rounded-lg border-gray-300 text-sm" aria-label="Search users"><x-hr.btn variant="secondary" size="sm">Search</x-hr.btn></form>
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>User</th><th>Linked person</th><th>HR role</th><th>Passcode</th><th class="text-right">Change</th></tr></thead><tbody>
            @foreach ($users as $u)
                <tr><td>{{ $u->name }}<p class="text-xs text-gray-500">{{ $u->email }}</p></td><td>{{ $u->person?->fullName() ?? '—' }}</td><td>{{ $u->hrRoleLabel() }}</td>
                    <td>@if (\App\Hr\Http\Middleware\EnsureHrUnlocked::required($u))@php $has = (bool) \App\Hr\Support\HrSettings::get(\App\Hr\Http\Controllers\PasscodeController::keyFor($u)); @endphp<span class="text-xs {{ $has ? 'text-emerald-700' : 'text-amber-700' }}">{{ $has ? 'Set' : 'Not set yet' }}</span>@if ($has && $u->id !== auth()->id())<form method="POST" action="{{ route('hr.passcode.reset', $u) }}" class="mt-1" data-confirm="Clear {{ $u->name }}'s passcode? They will choose a new one at next entry.">@csrf<button class="text-xs text-gray-500 hover:text-red-600">Reset</button></form>@endif@else<span class="text-xs text-gray-400">Not needed</span>@endif</td>
                    <td class="text-right">
                        @if ($u->isSuperAdmin())<span class="text-xs text-gray-500">Managed on the main site</span>
                        @elseif ($u->id === auth()->id())<span class="text-xs text-gray-500">Your own account</span>
                        @else
                            <form method="POST" action="{{ route('hr.settings.role', $u) }}" class="inline-flex gap-1" data-confirm="Change {{ $u->name }}'s HR role? Their sessions will be signed out.">@csrf @method('PUT')
                                <select name="role" class="rounded border-gray-300 py-1 text-xs" aria-label="Role"><option value="none">No HR access</option>@foreach (config('hr.roles') as $k => $r)<option value="{{ $k }}" @selected($u->hrRole() === $k)>{{ $r['label'] }}</option>@endforeach</select>
                                <x-hr.btn size="sm" variant="secondary">Save</x-hr.btn></form>
                        @endif
                    </td></tr>
            @endforeach
        </tbody></table></div>
        @if ($users->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $users->links() }}</div>@endif</x-hr.card>
        <p class="mt-3 text-xs text-gray-500">Line Manager and Employee share the same base access; a person becomes a line manager when others report to them in the org chart.</p>

    @elseif ($tab === 'rules')
        <form method="POST" action="{{ route('hr.settings.rules') }}" class="space-y-6">@csrf @method('PUT')
            <x-hr.card title="Working time">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-hr.field label="Work starts" name="work_start" type="time" required :value="$settings['work_start']" />
                    <x-hr.field label="Work ends" name="work_end" type="time" required :value="$settings['work_end']" />
                    <x-hr.field label="Late after (minutes)" name="late_after_minutes" type="number" step="1" required :value="$settings['late_after_minutes']" />
                    <x-hr.field label="Weekend days (1=Mon … 7=Sun)" name="weekend_days" required :value="$settings['weekend_days']" />
                    <x-hr.field label="Monthly hours" name="monthly_hours" type="number" required :value="$settings['monthly_hours']" />
                    <x-hr.field label="Overtime multiplier" name="overtime_multiplier" type="number" required :value="$settings['overtime_multiplier']" />
                    <x-hr.field label="Leave approved by" name="leave_approver" :options="['manager' => 'Line manager', 'hr' => 'HR team']" :value="$settings['leave_approver']" />
                </div>
            </x-hr.card>
            <x-hr.card title="Statutory payroll rates" subtitle="Defaults only. Confirm current TRA / NSSF / WCF rates before go-live.">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <x-hr.field label="NSSF employee" name="nssf_employee_rate" type="number" step="0.001" required :value="$settings['nssf_employee_rate']" />
                    <x-hr.field label="NSSF employer" name="nssf_employer_rate" type="number" step="0.001" required :value="$settings['nssf_employer_rate']" />
                    <x-hr.field label="SDL" name="sdl_rate" type="number" step="0.001" required :value="$settings['sdl_rate']" />
                    <x-hr.field label="WCF" name="wcf_rate" type="number" step="0.001" required :value="$settings['wcf_rate']" />
                    <x-hr.field label="PAYE bands (JSON: [upper limit, rate], null = no limit)" name="paye_bands" type="textarea" required :value="$settings['paye_bands']" class="sm:col-span-4" />
                </div>
            </x-hr.card>
            <x-hr.card title="Privacy">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-hr.field label="Mask report groups smaller than" name="small_group_threshold" type="number" step="1" required :value="$settings['small_group_threshold']" />
                    <x-hr.field label="Keep applicant data (months)" name="applicant_retention_months" type="number" step="1" required :value="$settings['applicant_retention_months']" />
                </div>
            </x-hr.card>
            <div class="flex justify-end"><x-hr.btn>Save rules</x-hr.btn></div>
        </form>

    @elseif ($tab === 'master')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ([
                ['Departments, teams & positions', 'Org structure and reporting lines', 'hr.org.index', 'building'],
                ['Leave types & public holidays', 'Entitlements, carry-over and the holiday calendar', 'hr.leave.index', 'sun'],
                ['Shift templates', 'Shift times and weekly rota', 'hr.shifts.index', 'clock'],
                ['Pay groups', 'Pay frequency and default allowances', 'hr.payroll.index', 'payroll'],
                ['Onboarding templates', 'Checklists by worker type', 'hr.onboarding.index', 'tasks'],
                ['Benefit plans', 'Plans and eligibility rules', 'hr.benefits.index', 'shield'],
            ] as [$t, $d, $r, $i])
                <a href="{{ route($r) }}" class="flex items-start gap-3 rounded-xl border border-gray-200 bg-white p-5 hover:border-indigo-300">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"><x-hr.icon :name="$i" class="h-5 w-5" /></span>
                    <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-xs text-gray-500">{{ $d }}</span></span>
                </a>
            @endforeach
        </div>

    @elseif ($tab === 'integrations')
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-hr.card title="Finance system" subtitle="HR prepares payroll; Finance verifies, posts and pays.">
                <dl class="fin-dl text-sm">
                    <dt>API URL</dt><dd class="break-all">{{ config('services.finance.url') ?: 'Not set' }}</dd>
                    <dt>API key</dt><dd>{{ $financeConfigured ? 'Set (hidden)' : 'Not set' }}</dd>
                    <dt>Mode</dt><dd>{{ $financeConfigured ? 'Live hand-off to Finance' : 'Local only: payroll is marked submitted but not sent' }}</dd>
                </dl>
                <form method="POST" action="{{ route('hr.settings.finance') }}" class="mt-4">@csrf<x-hr.btn variant="secondary" icon="link">Test connection</x-hr.btn></form>
                <p class="mt-3 text-xs text-gray-500">Set FINANCE_API_URL and FINANCE_API_KEY in .env. The key is created in Finance → Settings → Integrations with the payroll scope.</p>
            </x-hr.card>
            <x-hr.card title="Main MbunieHub site" subtitle="Users, sign-in and the staff table are shared.">
                <p class="text-sm text-gray-600">This system reads users and <code>finance_staff</code> from the main site database. HR tables use the <code>hr_</code> prefix and are added with additive migrations only. Email, SMS and payment sending are switched off.</p>
            </x-hr.card>
        </div>

    @else
        <form method="GET" class="fin-filter mb-4"><input type="hidden" name="tab" value="audit"><input name="q" value="{{ request('q') }}" placeholder="Search summary" class="rounded-lg border-gray-300 text-sm" aria-label="Search audit">
            <x-hr.btn variant="secondary" size="sm">Search</x-hr.btn>
            <x-hr.btn variant="secondary" size="sm" icon="shield" :href="route('hr.settings.index', ['tab' => 'audit', 'verify' => 1])">Verify chain</x-hr.btn>
            <x-hr.btn variant="secondary" size="sm" icon="download" :href="route('hr.settings.audit.export')">Export CSV</x-hr.btn></form>
        @if ($broken !== null)
            <div class="mb-4 rounded-xl border px-4 py-3 text-sm {{ $broken === 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900' }}">{{ $broken === 0 ? 'Audit chain intact: no record has been changed or removed.' : 'Audit chain broken at record #'.$broken.'. Investigate immediately.' }}</div>
        @endif
        <x-hr.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>#</th><th>Time</th><th>User</th><th>Event</th><th>Summary</th></tr></thead><tbody>
            @forelse ($logs as $l)<tr><td>{{ $l->id }}</td><td class="whitespace-nowrap">{{ $l->created_at?->format('d M Y H:i') }}</td><td>{{ $l->user_name ?? 'system' }}</td><td><code class="text-xs">{{ $l->event }}</code></td><td>{{ $l->summary }}</td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No audit records.</td></tr>@endforelse
        </tbody></table></div>
        @if ($logs->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $logs->links() }}</div>@endif</x-hr.card>
    @endif
</x-hr.layout>
