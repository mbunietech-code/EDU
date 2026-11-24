<x-dm.layout title="Settings" module="settings">
    <x-dm.page-head no="16" title="Settings & integrations" subtitle="Roles, publishing rules, channels, API connections, security and the audit log." />
    <x-dm.tabs :active="$tab" :tabs="['roles' => 'Roles & team', 'rules' => 'Publishing rules', 'channels' => 'Channels', 'integrations' => 'API connections', 'security' => 'Security', 'audit' => 'Audit log']" />

    @if ($tab === 'roles')
        <div class="mb-4 grid grid-cols-1 gap-3 md:grid-cols-3">
            @foreach (config('digital.roles') as $k => $r)<div class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-sm font-semibold">{{ $r['label'] }}</p><p class="mt-1 text-xs text-gray-500">{{ $r['description'] }}</p></div>@endforeach
        </div>
        <x-dm.card title="Role matrix" subtitle="Blueprint p.20 · enforced on the server for every action" flush class="mb-6"><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Permission</th>@foreach (config('digital.roles') as $r)<th class="text-center">{{ $r['label'] }}</th>@endforeach</tr></thead><tbody>
            @foreach (config('digital.permissions') as $k => $l)<tr><td>{{ $l }}</td>@foreach (config('digital.roles') as $r)<td class="text-center">@if (in_array($k, $r['permissions'], true))<x-dm.icon name="tick" class="mx-auto h-4 w-4 text-emerald-600" />@else<span class="text-gray-300">—</span>@endif</td>@endforeach</tr>@endforeach
        </tbody></table></div></x-dm.card>
        <form method="GET" class="fin-filter mb-4"><input type="hidden" name="tab" value="roles"><input name="q" value="{{ request('q') }}" placeholder="Find a main-site user (name or email)" class="rounded-lg border-gray-300 text-sm" aria-label="Search users"><x-dm.btn variant="secondary" size="sm">Search</x-dm.btn></form>
        <x-dm.card title="Invite officer / change role" subtitle="Gives an existing MbunieHub account a Digital role. No email is sent; their sessions are signed out." flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>User</th><th>Digital role</th><th>Passcode</th><th class="text-right">Change</th></tr></thead><tbody>
            @foreach ($users as $u)
                <tr><td>{{ $u->name }}<p class="text-xs text-gray-500">{{ $u->email }}</p></td><td>{{ $u->dmRoleLabel() }}</td>
                    <td>@if (\App\Digital\Http\Middleware\EnsureDigitalUnlocked::required($u))@php $has = (bool) \App\Digital\Support\DmSettings::get(\App\Digital\Http\Controllers\PasscodeController::keyFor($u)); @endphp<span class="text-xs {{ $has ? 'text-emerald-700' : 'text-amber-700' }}">{{ $has ? 'Set' : 'Not set yet' }}</span>@if ($has && $u->id !== auth()->id() && auth()->user()->isSuperAdmin())<form method="POST" action="{{ route('dm.passcode.reset', $u) }}" class="mt-1" data-confirm="Clear {{ $u->name }}'s passcode? They will choose a new one at next entry.">@csrf<button class="text-xs text-gray-500 hover:text-red-600">Reset</button></form>@endif@else<span class="text-xs text-gray-400">Not needed</span>@endif</td>
                    <td class="text-right">@if ($u->isSuperAdmin())<span class="text-xs text-gray-500">Managed on the main site</span>@elseif ($u->id === auth()->id())<span class="text-xs text-gray-500">Your own account</span>@else
                        <form method="POST" action="{{ route('dm.settings.role', $u) }}" class="inline-flex gap-1" data-confirm="Change {{ $u->name }}'s Digital role? Their sessions will be signed out.">@csrf @method('PUT')
                            <select name="role" class="rounded border-gray-300 py-1 text-xs" aria-label="Role"><option value="none">No access</option>@foreach (config('digital.roles') as $k => $r)<option value="{{ $k }}" @selected($u->dmRole() === $k)>{{ $r['label'] }}</option>@endforeach</select>
                            <x-dm.btn size="sm" variant="secondary">Save</x-dm.btn></form>@endif</td></tr>
            @endforeach
        </tbody></table></div>
        @if ($users->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $users->links() }}</div>@endif</x-dm.card>

    @elseif ($tab === 'rules')
        <form method="POST" action="{{ route('dm.settings.rules') }}" class="space-y-6">@csrf @method('PUT')
            <x-dm.card title="Approval and publishing">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <x-dm.field label="DMO self-approval" name="allow_self_approval" :options="['1' => 'Allowed and logged (one DMO)', '0' => 'Off: another approver decides']" :value="$settings['allow_self_approval']" />
                    <x-dm.field label="Minimum gap on one channel (minutes)" name="schedule_gap_minutes" type="number" step="1" required :value="$settings['schedule_gap_minutes']" />
                    <x-dm.field label="Mark as failed after (minutes late)" name="publish_grace_minutes" type="number" step="1" required :value="$settings['publish_grace_minutes']" />
                </div>
            </x-dm.card>
            <x-dm.card title="Audience and personal data">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-dm.field label="Reply target for normal messages (hours)" name="community_sla_hours" type="number" step="1" required :value="$settings['community_sla_hours']" />
                    <x-dm.field label="Keep lead personal data (months)" name="lead_retention_months" type="number" step="1" required :value="$settings['lead_retention_months']" />
                </div>
            </x-dm.card>
            <p class="text-xs text-gray-500">Timezone: Africa/Dar_es_Salaam. Currency: TZS. Changes are written to the audit log with the previous values.</p>
            <div class="flex justify-end"><x-dm.btn>Save rules</x-dm.btn></div>
        </form>

    @elseif ($tab === 'channels')
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>Account</th><th>Platform</th><th>Status</th><th>Owner</th><th>Last checked</th></tr></thead><tbody>
            @forelse ($channels as $c)<tr><td>{{ $c->name }}<p class="text-xs text-gray-500">{{ $c->handle }}</p></td><td>{{ dm_platform($c->platform) }}</td><td><x-dm.badge :status="$c->status" :label="str_replace('_', ' ', $c->status)" /></td><td>{{ $c->owner?->name ?? '—' }}</td><td>{{ $c->last_sync_at?->diffForHumans() ?? '—' }}</td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No accounts.</td></tr>@endforelse
        </tbody></table></div><p class="border-t border-gray-100 px-5 py-3 text-xs text-gray-500">Manage accounts on <a class="fin-link" href="{{ route('dm.channels.index') }}">Social Media Accounts</a>.</p></x-dm.card>

    @elseif ($tab === 'integrations')
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-dm.card title="Finance system" subtitle="Budget requests and vendor bills; Finance authorises payment">
                <dl class="fin-dl text-sm"><dt>API URL</dt><dd class="break-all">{{ config('services.finance.url') ?: 'Not set' }}</dd><dt>API key</dt><dd>{{ $financeConfigured ? 'Set (hidden)' : 'Not set' }}</dd>
                    <dt>Mode</dt><dd>{{ $financeConfigured ? 'Live hand-off to Finance' : 'Local only: requests are marked sent but not transmitted' }}</dd></dl>
                <form method="POST" action="{{ route('dm.settings.finance') }}" class="mt-4">@csrf<x-dm.btn variant="secondary" icon="link">Save & test connection</x-dm.btn></form>
                <p class="mt-3 text-xs text-gray-500">Create the key in Finance → Settings → Integrations (system: Digital Marketing) and put it in FINANCE_API_KEY.</p>
            </x-dm.card>
            <x-dm.card title="Social platform APIs" subtitle="Publishing, analytics sync and inboxes">
                <ul class="space-y-2 text-sm">
                    @foreach (config('digital.platforms') as $k => $l)<li class="flex items-center justify-between"><span>{{ $l }}</span><x-dm.badge status="draft" label="Not connected" /></li>@endforeach
                </ul>
                <p class="mt-3 text-xs text-gray-500">Each needs an approved developer app, OAuth with encrypted tokens and the platform's review. Blocked until those accounts and approvals exist.</p>
            </x-dm.card>
            <x-dm.card title="HR system"><p class="text-sm text-gray-600">Staff records stay in HR. When integrated, Digital officers are ordinary MbunieHub users with Digital roles.</p></x-dm.card>
        </div>

    @elseif ($tab === 'security')
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <x-dm.card title="In place">
                <ul class="space-y-2 text-sm">
                    @foreach (['Least privilege: 16 permission keys, checked on the server for every route', 'Role changes end the user\'s sessions and are audited', 'Hash-chained audit log of approvals, publishing, account changes and permissions', 'No social passwords or tokens stored', 'Lead exports limited to the DMO and logged; consent and retention per lead', 'CSV exports guarded against spreadsheet formula injection', 'Brand files kept on private storage, served only to signed-in users'] as $i)
                        <li class="flex gap-2"><x-dm.icon name="tick" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />{{ $i }}</li>
                    @endforeach
                </ul>
            </x-dm.card>
            <x-dm.card title="Needs the integration step">
                <ul class="space-y-2 text-sm">
                    @foreach (['Multi-factor sign-in (MFA) from the central MbunieHub login', 'Encrypted OAuth tokens and a secrets vault for platform APIs', 'Scheduled backups of the production database and storage'] as $i)
                        <li class="flex gap-2"><x-dm.icon name="clock" class="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />{{ $i }}</li>
                    @endforeach
                </ul>
            </x-dm.card>
        </div>

    @else
        <form method="GET" class="fin-filter mb-4"><input type="hidden" name="tab" value="audit"><input name="q" value="{{ request('q') }}" placeholder="Search summary" class="rounded-lg border-gray-300 text-sm" aria-label="Search audit">
            <x-dm.btn variant="secondary" size="sm">Search</x-dm.btn>
            <x-dm.btn variant="secondary" size="sm" icon="shield" :href="route('dm.settings.index', ['tab' => 'audit', 'verify' => 1])">Verify chain</x-dm.btn>
            <x-dm.btn variant="secondary" size="sm" icon="download" :href="route('dm.settings.audit.export')">Export CSV</x-dm.btn></form>
        @if ($broken !== null)
            <div class="mb-4 rounded-xl border px-4 py-3 text-sm {{ $broken === 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900' }}">{{ $broken === 0 ? 'Audit chain intact: no record has been changed or removed.' : 'Audit chain broken at record #'.$broken.'. Investigate immediately.' }}</div>
        @endif
        <x-dm.card flush><div class="fin-scroll"><table class="fin-table"><thead><tr><th>#</th><th>Time</th><th>User</th><th>Event</th><th>Summary</th></tr></thead><tbody>
            @forelse ($logs as $l)<tr><td>{{ $l->id }}</td><td class="whitespace-nowrap">{{ $l->created_at?->format('d M Y H:i') }}</td><td>{{ $l->user_name ?? 'system' }}</td><td><code class="text-xs">{{ $l->event }}</code></td><td>{{ $l->summary }}</td></tr>
            @empty<tr><td colspan="5" class="text-gray-500">No audit records.</td></tr>@endforelse
        </tbody></table></div>
        @if ($logs->hasPages())<div class="border-t border-gray-100 px-5 py-3">{{ $logs->links() }}</div>@endif</x-dm.card>
    @endif
</x-dm.layout>
