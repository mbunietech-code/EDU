<x-layouts.user :title="'View · '.$file->original_name" header="Research & Consultancy">

    <style>
        /* Secure reader: nothing here may be selected, dragged or printed. */
        #sv-root, #sv-root * { -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; }
        #sv-root textarea { -webkit-user-select: text; user-select: text; }
        #sv-pages canvas { display: block; width: 100%; height: auto; pointer-events: none; }
        #sv-root.sv-away #sv-pages { filter: blur(26px); }
        .sv-pin { position: absolute; width: 22px; height: 22px; margin: -11px 0 0 -11px; border-radius: 9999px; background: #4f46e5; color: #fff; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center; box-shadow: 0 0 0 3px #fff, 0 1px 4px rgba(0,0,0,.4); cursor: pointer; }
        .sv-pin.sent { background: #6b7280; }
        @media print { body * { display: none !important; } body::before { content: "Printing is disabled for this document."; display: block; font: 16px sans-serif; padding: 40px; } }
    </style>

    <div id="sv-root" class="mt-2" x-data="secureViewer()"@contextmenu.prevent @dragstart.prevent @copy.prevent @cut.prevent>
        <div class="mbui-page-header">
            <div class="min-w-0">
                <a href="{{ route('user.research-requests.show', $rr) }}" class="mbui-anchor text-sm">&larr; Back to {{ $rr->reference }}</a>
                <h1 class="mbui-title mt-1 [overflow-wrap:anywhere]">{{ $file->original_name }}</h1>
                <p class="mt-1 text-sm text-gray-500">
                    View only. @if ($canDownload) <a href="{{ route('user.research-requests.file', [$rr, $file]) }}" class="mbui-anchor">Download is now open</a>.@else Download opens when your work is 100% complete.@endif
                </p>
            </div>
        </div>

        @unless ($isPdf)
            <x-mbui.alert type="warning" class="mt-6">
                This file type cannot be shown in the secure reader yet. Ask the team to deliver a PDF copy for reading; the original unlocks when the work is complete.
            </x-mbui.alert>
        @else
        <div class="mt-4 grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-200 bg-white p-2.5 text-sm">
                    <span class="text-gray-600" x-text="status"></span>
                    @if ($canAnnotate)
                        <label class="inline-flex cursor-pointer items-center gap-2 font-medium text-gray-800">
                            <input type="checkbox" x-model="noteMode" class="rounded border-gray-300">
                            Add note mode <span class="font-normal text-gray-500">(click on the page where a change is needed)</span>
                        </label>
                    @endif
                </div>
                <div id="sv-pages" class="space-y-4" :class="noteMode ? 'cursor-crosshair' : ''"></div>
            </div>

            <aside class="space-y-4">
                <section class="mbui-card p-5">
                    <h2 class="text-sm font-semibold text-gray-900">Your changes</h2>
                    @if ($canAnnotate)
                        <p class="mt-1 text-xs text-gray-500">Turn on "Add note mode", click the exact place, and write what must change. When you are done, send them all to the team in one go.</p>
                    @else
                        <p class="mt-1 text-xs text-gray-500">Notes are closed because this request is not open any more.</p>
                    @endif
                    <ol class="mt-3 space-y-2" x-show="notes.length">
                        <template x-for="(n, i) in notes" :key="n.id">
                            <li class="rounded-lg border border-gray-200 p-2.5 text-sm" :class="n.sent ? 'bg-gray-50' : 'bg-white'">
                                <div class="flex items-start justify-between gap-2">
                                    <button type="button" class="text-left font-medium text-indigo-700" @click="goTo(n.page)" x-text="'Page ' + n.page"></button>
                                    <span x-show="n.sent" class="text-xs text-gray-500">sent</span>
                                    <button type="button" x-show="!n.sent" class="text-xs text-red-600" @click="removeNote(n)">Delete</button>
                                </div>
                                <p class="mt-1 whitespace-pre-line text-gray-700 [overflow-wrap:anywhere]" x-text="n.body"></p>
                            </li>
                        </template>
                    </ol>
                    <p class="mt-3 text-sm text-gray-500" x-show="!notes.length">No notes yet.</p>
                    @if ($canAnnotate)
                        <button type="button" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 mt-4 w-full" :disabled="!unsent || sending" :class="(!unsent || sending) ? 'opacity-50' : ''" @click="send()">
                            <span x-text="sending ? 'Sending…' : 'Send ' + unsent + ' change' + (unsent === 1 ? '' : 's') + ' to the team'"></span>
                        </button>
                        <p class="mt-2 text-xs text-red-600" x-show="error" x-text="error"></p>
                    @endif
                </section>
            </aside>
        </div>
        @endunless

        {{-- Away / blocked cover --}}
        <div x-show="cover" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-900/90 p-6 text-center text-white">
            <p class="max-w-sm text-lg font-semibold" x-text="cover"></p>
        </div>

        {{-- New note box --}}
        <div x-show="draft" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/40 p-4" @keydown.escape.window="draft = null">
            <div class="mbui-card w-full max-w-md p-5" @click.outside="draft = null">
                <h2 class="text-sm font-semibold text-gray-900">What should change here? <span class="font-normal text-gray-500" x-text="draft ? '(page ' + draft.page + ')' : ''"></span></h2>
                <textarea x-ref="noteText" x-model="draftText" rows="4" maxlength="1000" class="mbui-input mt-3" placeholder="e.g. Add two recent sources and fix the citation style here"></textarea>
                <div class="mt-3 flex justify-end gap-2">
                    <button type="button" class="inline-flex items-center justify-center rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50" @click="draft = null">Cancel</button>
                    <button type="button" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500" @click="saveNote()" :disabled="draftText.trim().length < 2">Save note</button>
                </div>
            </div>
        </div>
    </div>

    @if ($isPdf)
    <script src="{{ asset('vendor/pdfjs/pdf.min.js') }}"></script>
    <script>
        function secureViewer() {
            const cfg = {
                stream: @json(route('user.research-requests.viewer.stream', [$rr, $file])),
                notesUrl: @json(route('user.research-requests.viewer.notes', [$rr, $file])),
                eventUrl: @json(route('user.research-requests.viewer.event', [$rr, $file])),
                sendUrl: @json(route('user.research-requests.viewer.notes.send', $rr)),
                csrf: @json(csrf_token()),
                canAnnotate: @json($canAnnotate),
                worker: @json(asset('vendor/pdfjs/pdf.worker.min.js')),
                mark: @json('mbunietech'),
                who: @json($user->name.' · '.$user->email),
                ref: @json($rr->reference.' · '.now()->format('d M Y H:i')),
            };
            let pdfDoc = null; // kept outside Alpine's reactive proxy: pdf.js uses private fields
            const H = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf };

            return {
                status: 'Loading the document…', noteMode: false, notes: [], cover: '', error: '', sending: false,
                draft: null, draftText: '', wraps: [],

                get unsent() { return this.notes.filter(n => !n.sent).length; },

                async init() {
                    this.guard();
                    await this.loadNotes();
                    try {
                        pdfjsLib.GlobalWorkerOptions.workerSrc = cfg.worker;
                        const res = await fetch(cfg.stream, { credentials: 'same-origin', cache: 'no-store', headers: { ...H, 'X-Secure-Viewer': '1', 'Accept': 'application/pdf' } });
                        if (!res.ok) throw new Error('The document could not be opened (' + res.status + ').');
                        const data = new Uint8Array(await res.arrayBuffer());
                        pdfDoc = await pdfjsLib.getDocument({ data }).promise;
                        await this.renderAll();
                        this.status = pdfDoc.numPages + ' page' + (pdfDoc.numPages === 1 ? '' : 's') + ' · view only';
                    } catch (e) { this.status = e.message || 'Could not load the document.'; }
                },

                async renderAll() {
                    const host = document.getElementById('sv-pages');
                    host.innerHTML = '';
                    this.wraps = [];
                    const dpr = Math.min(window.devicePixelRatio || 1, 2);
                    for (let p = 1; p <= pdfDoc.numPages; p++) {
                        const page = await pdfDoc.getPage(p);
                        const base = page.getViewport({ scale: 1 });
                        const scale = (1100 / base.width) * dpr;
                        const vp = page.getViewport({ scale });
                        const wrap = document.createElement('div');
                        wrap.className = 'relative overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm';
                        wrap.dataset.page = p;
                        const canvas = document.createElement('canvas');
                        canvas.width = vp.width; canvas.height = vp.height;
                        await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp }).promise;
                        this.stamp(canvas);
                        wrap.appendChild(canvas);
                        const layer = document.createElement('div');
                        layer.className = 'absolute inset-0';
                        layer.addEventListener('click', ev => this.pick(ev, p, layer));
                        wrap.appendChild(layer);
                        host.appendChild(wrap);
                        this.wraps[p] = layer;
                    }
                    this.drawPins();
                },

                /** The watermark is painted INTO the page picture, so a screenshot or photo carries it too. */
                stamp(canvas) {
                    const c = canvas.getContext('2d'), w = canvas.width, h = canvas.height;
                    const size = Math.max(16, Math.round(w / 38));
                    c.save();
                    c.translate(w / 2, h / 2); c.rotate(-Math.PI / 6);
                    c.textAlign = 'center'; c.textBaseline = 'middle';
                    const stepY = size * 5.2, stepX = size * 22;
                    for (let y = -h; y <= h; y += stepY) {
                        for (let x = -w; x <= w; x += stepX) {
                            const off = (Math.round(y / stepY) % 2) ? stepX / 2 : 0;
                            c.fillStyle = 'rgba(79,70,229,0.17)'; c.font = '800 ' + (size * 1.7) + 'px sans-serif';
                            c.fillText(cfg.mark, x + off, y);
                            c.fillStyle = 'rgba(55,65,81,0.20)'; c.font = '600 ' + (size * 0.62) + 'px sans-serif';
                            c.fillText(cfg.who, x + off, y + size * 1.5);
                            c.fillText(cfg.ref, x + off, y + size * 2.15);
                        }
                    }
                    c.restore();
                    c.fillStyle = 'rgba(79,70,229,0.55)'; c.font = '700 ' + (size * 0.55) + 'px sans-serif'; c.textAlign = 'left';
                    c.fillText(cfg.mark + ' · ' + cfg.who + ' · ' + cfg.ref, size * 0.6, h - size * 0.6);
                },

                pick(ev, page, layer) {
                    if (!this.noteMode || !cfg.canAnnotate || ev.target.closest('.sv-pin')) return;
                    const r = layer.getBoundingClientRect();
                    this.draft = { page, x: ((ev.clientX - r.left) / r.width) * 100, y: ((ev.clientY - r.top) / r.height) * 100 };
                    this.draftText = '';
                    this.$nextTick(() => this.$refs.noteText && this.$refs.noteText.focus());
                },

                async loadNotes() {
                    try { const r = await fetch(cfg.notesUrl, { headers: H, credentials: 'same-origin' }); this.notes = (await r.json()).data || []; this.drawPins(); } catch (e) {}
                },

                drawPins() {
                    this.wraps.forEach(l => l && l.querySelectorAll('.sv-pin').forEach(n => n.remove()));
                    this.notes.forEach((n, i) => {
                        const layer = this.wraps[n.page]; if (!layer) return;
                        const pin = document.createElement('div');
                        pin.className = 'sv-pin' + (n.sent ? ' sent' : '');
                        pin.style.left = n.x + '%'; pin.style.top = n.y + '%';
                        pin.textContent = i + 1; pin.title = n.body;
                        layer.appendChild(pin);
                    });
                },

                async saveNote() {
                    const d = this.draft; if (!d) return;
                    const r = await fetch(cfg.notesUrl, { method: 'POST', credentials: 'same-origin', headers: { ...H, 'Content-Type': 'application/json' }, body: JSON.stringify({ page: d.page, x_pct: d.x, y_pct: d.y, body: this.draftText.trim() }) });
                    if (r.ok) { this.notes.push((await r.json()).data); this.draft = null; this.noteMode = false; this.drawPins(); }
                    else { this.error = 'The note could not be saved.'; }
                },

                async removeNote(n) {
                    const r = await fetch(cfg.notesUrl + '/' + n.id, { method: 'DELETE', credentials: 'same-origin', headers: H });
                    if (r.ok) { this.notes = this.notes.filter(x => x.id !== n.id); this.drawPins(); }
                },

                async send() {
                    this.sending = true; this.error = '';
                    try {
                        const r = await fetch(cfg.sendUrl, { method: 'POST', credentials: 'same-origin', headers: { ...H, 'Content-Type': 'application/json' }, body: '{}' });
                        const j = await r.json().catch(() => ({}));
                        if (r.ok && j.redirect) { window.location = j.redirect; return; }
                        this.error = j.message || (j.errors && Object.values(j.errors)[0][0]) || 'Could not send your changes.';
                    } finally { this.sending = false; }
                },

                goTo(p) { const el = document.querySelector('#sv-pages [data-page="' + p + '"]'); if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' }); },

                report(action) {
                    try { navigator.sendBeacon ? fetch(cfg.eventUrl, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { ...H, 'Content-Type': 'application/json' }, body: JSON.stringify({ action }) }) : null; } catch (e) {}
                },

                /** Make the usual ways of keeping the pages hard: keys, print, focus loss. */
                guard() {
                    const flash = (msg, ms = 2500) => { this.cover = msg; setTimeout(() => { this.cover = ''; }, ms); };
                    const root = document.getElementById('sv-root');
                    document.addEventListener('keydown', e => {
                        const k = (e.key || '').toLowerCase(), mod = e.ctrlKey || e.metaKey;
                        if (mod && ['s', 'p', 'c', 'x', 'a', 'u'].includes(k)) {
                            e.preventDefault(); e.stopPropagation();
                            this.report(k === 'p' ? 'print_attempt' : (k === 's' ? 'save_attempt' : 'copy_attempt'));
                            flash('This document is view only.');
                        }
                        if (e.key === 'F12' || (mod && e.shiftKey && ['i', 'j', 'c', 's'].includes(k))) { e.preventDefault(); }
                    }, true);
                    document.addEventListener('keyup', e => {
                        if (e.key === 'PrintScreen' || e.code === 'PrintScreen') {
                            try { navigator.clipboard.writeText('mbunietech · protected document'); } catch (x) {}
                            this.report('screenshot_key');
                            flash('Screenshots are not allowed on this document. Your name is on every page.', 3500);
                        }
                    });
                    window.addEventListener('beforeprint', () => { this.report('print_attempt'); });
                    window.addEventListener('blur', () => root.classList.add('sv-away'));
                    window.addEventListener('focus', () => root.classList.remove('sv-away'));
                    document.addEventListener('visibilitychange', () => root.classList.toggle('sv-away', document.hidden));
                    ['copy', 'cut'].forEach(t => document.addEventListener(t, e => { if (!e.target.closest('textarea')) { e.preventDefault(); this.report('copy_attempt'); } }));
                },
            };
        }
    </script>
    @endif
</x-layouts.user>
