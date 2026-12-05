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
            const ASK_AT = WARN_AT - 5000;      // ask the server just before the warning would show
            return {
                // last: what the countdown runs from. acted: the last time the person used this tab.
                warn: false, left: 60, last: Date.now(), acted: Date.now(), pinged: Date.now(), asked: false, asking: false,
                start() {
                    const mark = () => { if (!this.warn) { this.last = this.acted = Date.now(); } };
                    ['mousemove', 'keydown', 'scroll', 'click', 'touchstart', 'wheel'].forEach(e => window.addEventListener(e, mark, {passive: true}));
                    setInterval(() => this.tick(), 1000);
                },
                tick() {
                    // A page that is in use without mouse or keyboard (a live class) holds the session open.
                    if (window.idleGuardHold?.()) { this.last = this.acted = Date.now(); }
                    const idle = Date.now() - this.last;
                    // Never reload to find out: a page load counts as use, so quiet tabs would keep each other signed in.
                    if (idle < ASK_AT) { this.asked = false; } else if (!this.asked || idle >= LIMIT) { this.ask(); }
                    this.warn = idle >= WARN_AT;
                    this.left = Math.max(0, Math.ceil((LIMIT - idle) / 1000));
                    // Tell the server the person is active in this tab (at most once a minute).
                    if (!this.warn && Date.now() - this.acted < 60000 && Date.now() - this.pinged >= 60000) { this.ping(); }
                },
                ping() {
                    this.pinged = Date.now();
                    fetch(@js(route('session.ping')), {method: 'POST', headers: {'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
                        .then(r => { if (r.status === 401) { this.signedOut(); } })
                        .catch(() => {});
                },
                // The server knows about the other tabs: take its time left, or leave if it has signed us out.
                ask() {
                    if (this.asking) { return; }
                    this.asking = this.asked = true;
                    const at = Date.now();
                    fetch(@js(route('session.idle')), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store'})
                        .then(r => {
                            if (r.status === 401) { this.signedOut(); return null; }
                            if (!r.ok) { throw new Error(r.status); }
                            return r.json();
                        })
                        .then(answer => {
                            if (answer && this.acted <= at) { this.last = Date.now() - (LIMIT - answer.left * 1000); this.warn = answer.left <= 60; }
                        })
                        // No answer once time is up: do not leave the page on screen.
                        .catch(() => { if (Date.now() - this.last >= LIMIT) { window.location.reload(); } })
                        .finally(() => { this.asking = false; });
                },
                signedOut() { window.location.assign(@js(route('login'))); },
                stay() { this.last = this.acted = Date.now(); this.warn = false; this.ping(); },
            };
        }
    </script>
@endif
