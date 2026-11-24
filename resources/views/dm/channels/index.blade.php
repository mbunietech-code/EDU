<x-dm.layout title="Social accounts" module="channels">
    <x-dm.page-head no="02" title="Social media accounts" subtitle="Account inventory, profiles, connection health and who may use each account.">
        @if (dm_can('digital.channels'))<x-dm.btn icon="plus" type="button" x-data x-on:click="$dispatch('open-modal', 'channel')">Connect account</x-dm.btn>@endif
    </x-dm.page-head>
    <div class="mb-5 flex items-start gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700"><x-dm.icon name="shield" class="mt-0.5 h-4 w-4 text-gray-500" />
        <span>Live connections use each platform's official OAuth after its app review. This build records the accounts only: <strong>no social passwords or tokens are stored</strong>, and nothing is posted automatically.</span></div>
    @if ($channels->isEmpty())
        <x-dm.card><x-dm.empty title="No accounts yet" icon="globe">Add the MbunieHub pages on Facebook, Instagram, TikTok, YouTube, LinkedIn and X.</x-dm.empty></x-dm.card>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($channels as $c)
                @php $m = $latest[$c->id] ?? null; $health = $c->status === 'disconnected' ? 'disconnected' : ($c->status === 'needs_reconnect' ? 'needs_reconnect' : ($c->last_sync_at && $c->last_sync_at->gt(now()->subDays(7)) ? 'connected' : 'manual')); @endphp
                <x-dm.card x-data="{ edit: false, access: false }">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-gray-900 text-sm font-bold text-white">{{ strtoupper(mb_substr(dm_platform($c->platform), 0, 2)) }}</span>
                            <div><p class="text-sm font-semibold">{{ $c->name }}</p><p class="text-xs text-gray-500">{{ dm_platform($c->platform) }}{{ $c->handle ? ' · '.$c->handle : '' }}</p></div>
                        </div>
                        <x-dm.badge :status="$health" :label="['connected' => 'Checked this week', 'manual' => 'Manual (no API)', 'needs_reconnect' => 'Needs reconnect', 'disconnected' => 'Disconnected'][$health]" />
                    </div>
                    <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-lg bg-gray-50 py-2"><dt class="text-[11px] text-gray-500">Followers</dt><dd class="text-sm font-semibold">{{ dm_num($c->followers) }}</dd></div>
                        <div class="rounded-lg bg-gray-50 py-2"><dt class="text-[11px] text-gray-500">Engag. 30d</dt><dd class="text-sm font-semibold">{{ $m ? dm_num($m->eng) : '—' }}</dd></div>
                        <div class="rounded-lg bg-gray-50 py-2"><dt class="text-[11px] text-gray-500">Last data</dt><dd class="text-sm font-semibold">{{ $m ? dm_date($m->d, 'd M') : '—' }}</dd></div>
                    </dl>
                    <p class="mt-3 text-xs text-gray-500">Owner: {{ $c->owner?->name ?? '—' }} · access: {{ count($c->access_user_ids ?? []) }} people{{ $c->last_sync_at ? ' · checked '.$c->last_sync_at->diffForHumans() : '' }}</p>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs">
                        @if ($c->profile_url)<a href="{{ $c->profile_url }}" target="_blank" rel="noopener noreferrer" class="fin-link">View profile</a>@endif
                        @if (dm_can('digital.channels'))
                            <button type="button" class="fin-link" @click="edit = !edit">Edit</button>
                            <button type="button" class="fin-link" @click="access = !access">Assign access</button>
                            <form method="POST" action="{{ route('dm.channels.status', $c) }}">@csrf<input type="hidden" name="action" value="synced"><button class="fin-link">Mark checked</button></form>
                            @if ($c->status !== 'needs_reconnect')<form method="POST" action="{{ route('dm.channels.status', $c) }}">@csrf<input type="hidden" name="action" value="reconnect"><button class="fin-link">Needs reconnect</button></form>@endif
                            @if ($c->status !== 'disconnected')<form method="POST" action="{{ route('dm.channels.status', $c) }}" data-confirm="Disconnect this account?">@csrf<input type="hidden" name="action" value="disconnect"><button class="text-gray-500 hover:text-red-600">Disconnect</button></form>@endif
                        @endif
                    </div>
                    @if (dm_can('digital.channels'))
                        <form x-show="edit" x-cloak method="POST" action="{{ route('dm.channels.update', $c) }}" class="mt-4 space-y-3 rounded-lg bg-gray-50 p-3">@csrf @method('PUT')
                            <input type="hidden" name="platform" value="{{ $c->platform }}">
                            <x-dm.field label="Name" name="name" required :value="$c->name" /><x-dm.field label="Handle" name="handle" :value="$c->handle" />
                            <x-dm.field label="Profile URL" name="profile_url" type="url" :value="$c->profile_url" /><x-dm.field label="Followers" name="followers" type="number" step="1" min="0" :value="$c->followers" />
                            <x-dm.field label="Owner" name="owner_user_id" :options="$users" blank="—" :value="$c->owner_user_id" />
                            <x-dm.btn size="sm">Save</x-dm.btn></form>
                        <form x-show="access" x-cloak method="POST" action="{{ route('dm.channels.access', $c) }}" class="mt-4 space-y-2 rounded-lg bg-gray-50 p-3">@csrf
                            <p class="text-xs text-gray-500">People who may use this account through the platform's own team access:</p>
                            @foreach ($users as $id => $n)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="user_ids[]" value="{{ $id }}" @checked(in_array($id, $c->access_user_ids ?? [])) class="rounded border-gray-300 text-indigo-600">{{ $n }}</label>@endforeach
                            <x-dm.btn size="sm">Save access</x-dm.btn></form>
                    @endif
                </x-dm.card>
            @endforeach
        </div>
    @endif
    @if (dm_can('digital.channels'))
        <x-dm.modal name="channel" title="Connect account">
            <form method="POST" action="{{ route('dm.channels.store') }}" class="space-y-4">@csrf
                <x-dm.field label="Platform" name="platform" required :options="config('digital.platforms')" />
                <x-dm.field label="Account name" name="name" required placeholder="MbunieHub Instagram" />
                <div class="grid grid-cols-2 gap-3"><x-dm.field label="Handle" name="handle" placeholder="@mbuniehub" /><x-dm.field label="Followers" name="followers" type="number" step="1" min="0" /></div>
                <x-dm.field label="Profile URL" name="profile_url" type="url" placeholder="https://…" />
                <x-dm.field label="Owner" name="owner_user_id" :options="$users" blank="—" />
                <x-dm.field label="Notes (never a password)" name="connection_note" type="textarea" />
                <div class="flex justify-end"><x-dm.btn>Save account</x-dm.btn></div></form>
        </x-dm.modal>
    @endif
</x-dm.layout>
