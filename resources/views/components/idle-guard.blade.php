{{-- Signs staff out after 10 minutes without movement. The page tells the server it is still in use only while the person moves, types, scrolls or clicks, or is inside a live class. --}}
@php
    $guarded = \App\Http\Middleware\IdleLogout::applies(auth()->user());
    $sw = app()->getLocale() === 'sw';
@endphp
@if ($guarded)
    <div x-data="idleGuard()" x-init="start()" x-show="warn" x-cloak role="alertdialog" aria-live="assertive"
         class="fixed inset-x-0 bottom-4 z-[100] mx-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-gray-300 bg-white p-4 shadow-lg">
        <p class="text-sm font-semibold text-gray-900">{{ $sw ? 'Bado upo?' : 'Are you still there?' }}</p>
        <p class="mt-1 text-sm text-gray-600">
            {{ $sw ? 'Utatolewa kwenye mfumo baada ya' : 'You will be signed out in' }}
            <span class="font-semibold tabular-nums" x-text="left"></span>
            {{ $sw ? 'sekunde kwa sababu hakuna shughuli.' : 'seconds because there has been no activity.' }}
        </p>
        <button type="button" @click="stay()" class="mt-3 rounded-lg bg-gray-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-gray-700">
            {{ $sw ? 'Baki nimeingia' : 'Stay signed in' }}
        </button>
    </div>
    <script>
        function idleGuard() {
            const LIMIT = {{ \App\Http\Middleware\IdleLogout::SECONDS }} * 1000;
            const WARN_AT = LIMIT - 60000;
            return {
                warn: false, left: 60, last: Date.now(), pinged: Date.now(),
                start() {
                    const mark = () => { if (!this.warn) { this.last = Date.now(); } };
                    ['mousemove', 'keydown', 'scroll', 'click', 'touchstart', 'wheel'].forEach(e => window.addEventListener(e, mark, {passive: true}));
                    setInterval(() => this.tick(), 1000);
                },
                tick() {
                    // A page that is in use without mouse or keyboard (a live class) holds the session open.
                    if (window.idleGuardHold?.()) { this.last = Date.now(); }
                    const idle = Date.now() - this.last;
                    if (idle >= LIMIT) { window.location.reload(); return; }     // the server signs the session out
                    this.warn = idle >= WARN_AT;
                    this.left = Math.max(0, Math.ceil((LIMIT - idle) / 1000));
                    // Tell the server the person is active (at most once a minute).
                    if (!this.warn && idle < 60000 && Date.now() - this.pinged >= 60000) { this.ping(); }
                },
                ping() {
                    this.pinged = Date.now();
                    fetch(@js(route('session.ping')), {method: 'POST', headers: {'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                        .then(r => { if (r.status === 401) { window.location.reload(); } })
                        .catch(() => {});
                },
                stay() { this.last = Date.now(); this.warn = false; this.ping(); },
            };
        }
    </script>
@endif
