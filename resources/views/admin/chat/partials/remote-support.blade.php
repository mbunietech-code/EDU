@php
    $engineReady = filled(config('remote_support.meshcentral_url'));
    $enabled = (bool) config('remote_support.enabled');
    $open = $remoteSupport?->isOpen();
    $supportLink = $open ? route('remote-support.show', $remoteSupport->token) : null;
    $inApp = app(\App\Services\RemoteSupportSigner::class)->isReady();
    $allowed = $open && $remoteSupport->status === \App\Models\RemoteSupportSession::STATUS_ALLOWED;
@endphp

<div class="mt-4 shrink-0 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-sm font-semibold text-gray-900">Remote support</p>
            <p class="mt-0.5 text-xs text-gray-500">Request control of the customer's computer. The customer must allow it first.</p>
        </div>

        @if (! $open)
            <form method="POST" action="{{ route('admin.chat.remote-support.store', $conversation) }}">
                @csrf
                <button type="submit" @disabled(! $enabled)
                        class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3 py-2 text-xs font-semibold text-white hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 17.25v1.007a3 3 0 01-.879 2.122L7.5 21h9l-.621-.621A3 3 0 0115 18.257V17.25m6-12V15a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 15V5.25m18 0A2.25 2.25 0 0018.75 3H5.25A2.25 2.25 0 003 5.25m18 0V12a2.25 2.25 0 01-2.25 2.25H5.25A2.25 2.25 0 013 12V5.25" />
                    </svg>
                    Request remote support
                </button>
            </form>
        @endif
    </div>

    @if (! $enabled)
        <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">Remote support is turned off. Set <code class="font-mono">REMOTE_SUPPORT_ENABLED=true</code> to use it.</p>
    @elseif (! $engineReady)
        <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
            The remote control engine is not connected yet. Set <code class="font-mono">MESHCENTRAL_URL</code> after deploying MeshCentral
            (see <code class="font-mono">deploy/meshcentral/README.md</code>). The request and consent flow works now; screen control starts once it is connected.
        </p>
    @endif

    @if ($open)
        <div class="mt-3 rounded-lg border border-gray-200 bg-gray-50 p-3"
             x-data="{ copied: false, changed: false }"
             @if (! $allowed)
                 x-init="const wait = setInterval(() => fetch(@js(route('admin.chat.remote-support.status', $remoteSupport)), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                     .then(r => r.ok ? r.json() : null)
                     .then(d => { if (d && d.status !== 'pending') { changed = true; clearInterval(wait); } })
                     .catch(() => {}), 5000)"
             @endif>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset {{ $remoteSupport->statusClasses() }}">
                    {{ $remoteSupport->statusLabel() }}
                </span>
                <span class="text-xs text-gray-500">Code</span>
                <span class="rounded bg-white px-2 py-0.5 font-mono text-sm font-bold tracking-widest text-gray-900 ring-1 ring-gray-200">{{ $remoteSupport->code }}</span>
                <span class="text-xs text-gray-500">Ends {{ $remoteSupport->expires_at?->format('H:i') }}</span>
            </div>

            <div class="mt-2 flex flex-wrap items-center gap-2">
                <input type="text" readonly value="{{ $supportLink }}"
                       class="min-w-0 flex-1 rounded-lg border-gray-300 bg-white px-2 py-1.5 font-mono text-[11px] text-gray-600">
                <button type="button" @click="navigator.clipboard.writeText(@js($supportLink)); copied = true; setTimeout(() => copied = false, 1500)"
                        class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100">
                    <span x-show="! copied">Copy link</span>
                    <span x-show="copied" x-cloak>Copied</span>
                </button>
                @if ($inApp && $allowed)
                    <a href="{{ route('admin.chat.remote-support.screen', $remoteSupport) }}"
                       class="rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-gray-700">Open screen</a>
                @elseif (! $inApp && $engineReady)
                    <a href="{{ config('remote_support.meshcentral_url') }}" target="_blank" rel="noopener"
                       class="rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-gray-700">Open MeshCentral</a>
                @endif
                <form method="POST" action="{{ route('admin.chat.remote-support.end', $remoteSupport) }}">
                    @csrf
                    <button type="submit" class="rounded-lg border border-red-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">End session</button>
                </form>
            </div>

            @if (! $allowed)
                <div x-show="changed" x-cloak class="mt-2 flex flex-wrap items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2">
                    <span class="text-xs font-semibold text-gray-900">The customer has answered.</span>
                    <button type="button" @click="window.location.reload()"
                            class="rounded-lg bg-gray-900 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-gray-700">Refresh</button>
                </div>
            @endif

            <p class="mt-2 text-[11px] text-gray-500">Send the link to the customer. They open it, read the consent text and press Allow. Every step is logged.</p>
        </div>
    @elseif ($remoteSupport)
        <p class="mt-3 text-xs text-gray-500">
            Last session <span class="font-semibold">{{ $remoteSupport->statusLabel() }}</span>
            ({{ $remoteSupport->updated_at?->diffForHumans() }}). Request a new one when needed.
        </p>
    @endif
</div>
