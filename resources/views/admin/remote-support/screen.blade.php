<x-layouts.admin title="Remote support" header="Remote support">
    <div x-data="remoteScreen()" x-init="start()">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 shadow-sm">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-semibold text-gray-900">{{ $session->user?->name }}</span>
                <span class="text-xs text-gray-500">Code</span>
                <span class="rounded bg-gray-50 px-2 py-0.5 font-mono text-sm font-bold tracking-widest text-gray-900 ring-1 ring-gray-200">{{ $session->code }}</span>
                <span class="text-xs text-gray-500">Ends</span>
                <span class="text-xs font-semibold text-gray-700">{{ $session->expires_at?->format('H:i') }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($screenUrl)
                    <button type="button" x-show="live" @click="fullscreen()"
                            class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100">Full screen</button>
                @endif
                <a href="{{ $session->conversation_id ? route('admin.chat.show', $session->conversation_id) : route('admin.chat.index') }}"
                   class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-100">Back to chat</a>
                <form method="POST" action="{{ route('admin.chat.remote-support.end', $session) }}" x-show="live">
                    @csrf
                    <input type="hidden" name="from_screen" value="1">
                    <button type="submit" class="rounded-lg border border-red-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">End session</button>
                </form>
            </div>
        </div>

        @if ($screenUrl)
            <p class="mt-3 text-xs text-gray-500" x-show="live">When the customer runs the support app, their computer appears below. Click it, open Desktop and press Connect. They are asked to accept on their computer.</p>

            <div x-ref="stage" x-show="live" class="mt-2 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                <iframe x-ref="frame" src="{{ $screenUrl }}" title="Customer screen"
                        class="block w-full" style="height: calc(100vh - 15rem); min-height: 480px; border: 0;"
                        allow="clipboard-read; clipboard-write; fullscreen" allowfullscreen referrerpolicy="no-referrer"></iframe>
            </div>

            <div x-show="! live" x-cloak class="mt-3 rounded-xl border border-gray-200 bg-white p-6 text-center shadow-sm">
                <p class="text-sm font-semibold text-gray-900">This remote support session has ended.</p>
                <p class="mt-1 text-xs text-gray-500">The screen was closed here. Ask the customer to close the support app too.</p>
            </div>
        @else
            <div class="mt-3 rounded-xl border border-gray-200 bg-white p-6 text-center shadow-sm">
                <p class="text-sm font-semibold text-gray-900">The remote support server did not answer.</p>
                <p class="mt-1 text-xs text-gray-500">Try again in a moment. If it keeps failing, tell the system administrator.</p>
                <a href="{{ route('admin.chat.remote-support.screen', $session) }}"
                   class="mt-3 inline-flex rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-gray-700">Try again</a>
            </div>
        @endif
    </div>

    @push('scripts')
        <script>
            function remoteScreen() {
                return {
                    live: @js($screenUrl !== null),
                    timers: [],
                    start() {
                        if (! this.live) { return; }
                        this.timers.push(setInterval(() => this.check(), 5000));
                        // Mouse and keys inside the remote screen never reach this page, so tell the
                        // idle guard the person is here while that screen has the focus. The session's
                        // own time limit still ends it.
                        this.timers.push(setInterval(() => {
                            if (! document.hidden && document.hasFocus() && document.activeElement === this.$refs.frame) {
                                window.dispatchEvent(new Event('mousemove'));
                            }
                        }, 20000));
                    },
                    check() {
                        fetch(@js(route('admin.chat.remote-support.status', $session)), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                            .then(r => {
                                if (r.status === 401 || r.status === 403) { this.stop(); return null; }
                                return r.ok ? r.json() : null;
                            })
                            .then(d => { if (d && ! d.open) { this.stop(); } })
                            .catch(() => {});
                    },
                    stop() {
                        // Removing the frame is what cuts the connection from this side.
                        this.live = false;
                        this.timers.forEach(clearInterval);
                        if (document.fullscreenElement) { document.exitFullscreen(); }
                        this.$refs.frame?.remove();
                    },
                    fullscreen() { this.$refs.stage.requestFullscreen?.(); },
                };
            }
        </script>
    @endpush
</x-layouts.admin>
