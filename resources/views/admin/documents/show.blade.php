<x-layouts.admin :title="$document->title" header="Documents">

    {{-- WordCraft shows a "Get the Missing Fonts" box when a Word file uses a font we cannot ship (Aptos, Calibri...). It shows the text in a close substitute, so the box only gets in the way: switch it off in the editor's own saved preferences before the editor starts. --}}
    <script>
        (function () {
            try {
                var key = 'wordcraft/config.toml', cfg = localStorage.getItem(key);
                if (cfg === null) { cfg = 'schema_version = 1\n'; }
                if (/^fontDownloadNotice\s*=/m.test(cfg)) { cfg = cfg.replace(/^fontDownloadNotice\s*=.*$/m, 'fontDownloadNotice = false'); }
                else { cfg = cfg.replace(/^(schema_version\s*=.*)$/m, '$1\nfontDownloadNotice = false'); }
                localStorage.setItem(key, cfg);
            } catch (e) { /* private mode: the box simply stays */ }
        })();
    </script>
    <style>
        /* Full screen: the bar stays on top, the editor takes every remaining pixel. */
        #doc-root.doc-full { position: fixed; inset: 0; z-index: 60; }
        #doc-root:fullscreen, #doc-root.doc-full { display: flex; flex-direction: column; background: #f9fafb; padding: .75rem; overflow: auto; }
        #doc-root:fullscreen .doc-grid, #doc-root.doc-full .doc-grid { flex: 1 1 auto; min-height: 0; grid-template-rows: minmax(0, 1fr); }
        #doc-root:fullscreen .doc-grid iframe, #doc-root.doc-full .doc-grid iframe { height: 100% !important; min-height: 0 !important; }
        #doc-root:fullscreen .doc-grid aside, #doc-root.doc-full .doc-grid aside { max-height: 100% !important; }
    </style>
    @php $editorUrl = asset('vendor/wordcraft/index.html').'?host=parent&author='.urlencode(auth()->user()->name); @endphp

    <div id="doc-root" x-ref="root" :class="{ 'doc-full': expanded }" x-data="docEditor({
            canEdit: @js($canEdit),
            version: {{ (int) $document->current_version }},
            title: @js($document->title),
            lastSaved: @js($document->last_saved_at?->toIso8601String()),
            fileUrl: @js(route('admin.documents.file', $document)),
            saveUrl: @js(route('admin.documents.save', $document)),
            renameUrl: @js(route('admin.documents.rename', $document)),
            versionsUrl: @js(route('admin.documents.versions', $document)),
            origin: @js(request()->getSchemeAndHttpHost()),
            grammarUrl: @js(route('admin.documents.grammar', $document)),
            grammarOn: @js(app(\App\Services\LanguageToolClient::class)->enabled()),
            requestsUrl: @js(route('admin.documents.requests')),
            pdfUrl: @js(route('admin.documents.attach-pdf', $document)),
            canAttach: @js(auth()->user()->can('research_requests.manage')),
            canRequests: @js(auth()->user()->can('research_requests.view')),
            author: @js(auth()->user()->name),
        })" class="space-y-3">

        {{-- Bar: title, save status and actions --}}
        <div class="mbui-card flex flex-wrap items-center gap-3 p-3">
            <a href="{{ route('admin.documents.index') }}" class="text-sm text-gray-500 hover:text-gray-800">&larr; Documents</a>
            <input type="text" x-model="title" @change="rename()" :readonly="!canEdit" maxlength="180" aria-label="Document title"
                class="min-w-0 flex-1 rounded-lg border border-transparent px-2 py-1 text-base font-semibold text-gray-900 hover:border-gray-200 focus:border-indigo-400 focus:outline-none">
            <span class="text-sm" :class="{ 'text-green-700': state === 'saved', 'text-amber-700': state === 'dirty' || state === 'saving', 'text-red-700': state === 'error' || state === 'conflict', 'text-gray-500': state === 'loading' }" x-text="statusText" role="status"></span>
            <template x-if="canEdit">
                <button type="button" @click="saveNow()" :disabled="!ready || state === 'saving'" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">Save</button>
            </template>
            <template x-if="canEdit">
                <button type="button" @click="insOpen = !insOpen" :disabled="!ready" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">Insert</button>
            </template>
            <template x-if="canEdit">
                <button type="button" @click="openGrammar()" :disabled="!ready" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">Check grammar</button>
            </template>
            <button type="button" @click="toggleFull()" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50" title="Full screen (Alt+Shift+F). Press Esc to leave." x-text="full ? 'Exit full screen' : 'Full screen'"></button>
            <button type="button" @click="keysOpen = !keysOpen" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50" title="Keyboard shortcuts (Alt+Shift+K)">Shortcuts</button>
            <button type="button" @click="openVersions()" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Versions</button>
            <a :href="downloadUrl()" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Download .docx</a>
            @if ($isOwner)
                <button type="button" @click="shareOpen = !shareOpen" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Share</button>
            @endif
        </div>

        @unless ($canEdit)
            <p class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm text-sky-800">You can read this document but not change it. Edits you make here are not saved.</p>
        @endunless
        <p x-show="state === 'conflict'" x-cloak class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">
            Someone else saved a newer version while you were editing. Your changes were not saved over theirs. Press <strong>Save</strong> to download your own copy as a file, then reload this page to see the latest version.
        </p>
        <p x-show="failed" x-cloak class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" x-text="failed"></p>

        <div x-show="insOpen && canEdit" x-cloak class="mbui-card p-4">
            <h2 class="mbui-section-label">Insert into the document</h2>
            <p class="mt-1 text-xs text-gray-500">Click inside the document where it should go, then pick what to add. It goes in at the cursor.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" @click="put(today())" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Today's date</button>
                <button type="button" @click="put(author)" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">My name</button>
            </div>
            <p x-show="pdfMsg" x-cloak class="mt-3 text-sm text-gray-700" x-text="pdfMsg" role="status"></p>
            <template x-if="canRequests">
                <div class="mt-4">
                    <label class="mbui-label" for="rr_q">Research request</label>
                    <input id="rr_q" type="search" x-model="rrQ" @input.debounce.300ms="findRequests()" @focus="if (!rrList.length) findRequests()" placeholder="Search by RR number or title" class="mbui-input mt-1 max-w-md">
                    <p class="mt-2 text-xs text-gray-500" x-show="rrDone && !rrList.length">No research requests match.</p>
                    <ul class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200">
                        <template x-for="r in rrList" :key="r.reference">
                            <li class="flex flex-wrap items-center justify-between gap-2 p-2 text-sm">
                                <span class="min-w-0"><span class="font-semibold text-gray-900" x-text="r.reference"></span> <span class="text-gray-700" x-text="r.title"></span> <span class="text-gray-500" x-text="r.customer ? '(' + r.customer + ')' : ''"></span></span>
                                <span class="flex shrink-0 gap-1">
                                    <button type="button" @click="put(r.reference)" class="rounded border border-gray-300 px-2 py-1 text-xs hover:bg-gray-50">Number</button>
                                    <button type="button" @click="put(r.title)" class="rounded border border-gray-300 px-2 py-1 text-xs hover:bg-gray-50">Title</button>
                                    <button type="button" @click="put(r.customer)" :disabled="!r.customer" class="rounded border border-gray-300 px-2 py-1 text-xs hover:bg-gray-50 disabled:opacity-40">Customer</button>
                                    <button type="button" x-show="canAttach" @click="attachPdf(r)" :disabled="pdfBusy" class="rounded border border-gray-300 px-2 py-1 text-xs hover:bg-gray-50 disabled:opacity-50" title="Saves a PDF of this document on the request as an internal note. The customer cannot see it.">PDF to request</button>
                                    <button type="button" @click="put(r.reference + ' - ' + r.title + ' (' + r.customer + ', ' + r.level + ')')" class="rounded border border-indigo-300 px-2 py-1 text-xs text-indigo-700 hover:bg-indigo-50">All</button>
                                </span>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>
        </div>
        <div x-show="keysOpen" x-cloak class="mbui-card p-4">
            <h2 class="mbui-section-label">Keyboard shortcuts</h2>
            <p class="mt-1 text-xs text-gray-500">These work whether the cursor is in the page or inside the document. The editor has its own shortcuts as well (Ctrl+B, Ctrl+I, Ctrl+Z, Ctrl+F and so on).</p>
            <dl class="mt-3 grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2">
                <template x-for="k in keyList()" :key="k.keys">
                    <div class="flex items-center justify-between gap-3 border-b border-gray-100 pb-1"><dt class="text-gray-700" x-text="k.label"></dt><dd><kbd class="rounded border border-gray-300 bg-gray-50 px-1.5 py-0.5 font-mono text-xs text-gray-800" x-text="k.keys"></kbd></dd></div>
                </template>
            </dl>
        </div>

        @if ($isOwner)
            <div x-show="shareOpen" x-cloak class="mbui-card p-4">
                <h2 class="mbui-section-label">Share with the team</h2>
                <form method="POST" action="{{ route('admin.documents.share', $document) }}" class="mt-3 flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="min-w-[14rem] flex-1"><label class="mbui-label" for="sh_email">Team member's email</label><input id="sh_email" type="email" name="email" required class="mbui-input mt-1"></div>
                    <div><label class="mbui-label" for="sh_role">Can</label><select id="sh_role" name="role" class="mbui-input mt-1"><option value="view">View</option><option value="edit">Edit</option></select></div>
                    <x-mbui.button type="submit">Share</x-mbui.button>
                </form>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @forelse ($shares as $s)
                        <li class="flex items-center justify-between py-2">
                            <span>{{ $s->user->name }} <span class="text-gray-400">{{ $s->user->email }}</span> &middot; {{ $s->role === 'edit' ? 'can edit' : 'can view' }}</span>
                            <form method="POST" action="{{ route('admin.documents.unshare', [$document, $s]) }}">@csrf @method('DELETE')<button class="text-xs font-medium text-red-600">Remove</button></form>
                        </li>
                    @empty
                        <li class="py-2 text-gray-400">Not shared with anyone.</li>
                    @endforelse
                </ul>
                <form method="POST" action="{{ route('admin.documents.destroy', $document) }}" class="mt-3" onsubmit="return confirm('Delete this document and all its versions? This cannot be undone.')">
                    @csrf @method('DELETE')<button class="text-xs font-medium text-red-600 hover:text-red-800">Delete this document</button>
                </form>
            </div>
        @endif

        @if ($installed)
            <div class="doc-grid grid gap-3" :class="(versionsOpen || grammarOpen) ? 'lg:grid-cols-[1fr_20rem]' : ''">
                <iframe x-ref="frame" src="{{ $editorUrl }}" title="Document editor" allow="fullscreen; clipboard-read; clipboard-write" allowfullscreen
                    class="w-full rounded-xl border border-gray-200 bg-white" style="height: calc(100vh - 15rem); min-height: 560px;"></iframe>

                <aside x-show="versionsOpen" x-cloak class="mbui-card max-h-[calc(100vh-15rem)] overflow-y-auto p-4">
                    <div class="flex items-center justify-between"><h2 class="mbui-section-label">Version history</h2><button type="button" class="text-xs text-gray-500" @click="versionsOpen = false">Close</button></div>
                    <ul class="mt-3 divide-y divide-gray-100 text-sm">
                        <template x-for="v in versions" :key="v.version">
                            <li class="py-2">
                                <p class="font-medium text-gray-900">Version <span x-text="v.version"></span> <span x-show="v.current" class="rounded bg-green-100 px-1.5 text-xs text-green-800">current</span></p>
                                <p class="text-xs text-gray-500"><span x-text="kindLabel(v.kind)"></span> by <span x-text="v.by"></span>, <span x-text="when(v.at)"></span></p>
                                <div class="mt-1 flex gap-3 text-xs">
                                    <a :href="versionUrl(v.version, 'download')" class="font-medium text-indigo-600">Download</a>
                                    <template x-if="canEdit && !v.current">
                                        <form method="POST" :action="versionUrl(v.version, 'restore')" @submit="return confirm('Restore this version as a new version?')">
                                            <input type="hidden" name="_token" value="{{ csrf_token() }}"><button class="font-medium text-indigo-600">Restore</button>
                                        </form>
                                    </template>
                                </div>
                            </li>
                        </template>
                    </ul>
                </aside>

                <aside x-show="grammarOpen" x-cloak class="mbui-card max-h-[calc(100vh-15rem)] overflow-y-auto p-4" aria-label="Grammar and spelling">
                    <div class="flex items-center justify-between"><h2 class="mbui-section-label">Grammar and spelling</h2><button type="button" class="text-xs text-gray-500" @click="grammarOpen = false">Close</button></div>
                    <template x-if="!grammarOn">
                        <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">The checker is not set up on this server yet. Your text is never sent to a public service: an administrator needs to point <code>LANGUAGETOOL_URL</code> at our own LanguageTool server.</p>
                    </template>
                    <template x-if="grammarOn">
                        <div class="mt-3 space-y-3">
                            <div class="flex items-center gap-2">
                                <select x-model="gLang" class="mbui-input !py-1 text-sm" aria-label="Language">
                                    <option value="en-US">English (US)</option><option value="en-GB">English (UK)</option><option value="auto">Detect the language</option>
                                </select>
                                <button type="button" @click="runGrammar()" :disabled="gState === 'checking'" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50" x-text="gState === 'checking' ? 'Checking...' : 'Check now'"></button>
                            </div>
                            <p x-show="gMsg" x-cloak class="rounded-lg border border-red-200 bg-red-50 p-2 text-sm text-red-800" x-text="gMsg"></p>
                            <p x-show="gState === 'done' && gIssues.length === 0" x-cloak class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800">No problems found.</p>
                            <p x-show="gIssues.length" x-cloak class="text-xs text-gray-500"><span x-text="gIssues.length"></span> to look at. Saving is separate: apply what you want, then Save.</p>
                            <ul class="divide-y divide-gray-100 text-sm">
                                <template x-for="i in gIssues" :key="i.id">
                                    <li class="py-3">
                                        <p class="text-xs font-medium uppercase tracking-wide text-gray-400" x-text="i.category || 'Check'"></p>
                                        <p class="mt-0.5"><span class="rounded bg-red-50 px-1 font-medium text-red-700" x-text="i.flagged"></span></p>
                                        <p class="mt-1 text-gray-600" x-text="i.message"></p>
                                        <p x-show="i.stale" x-cloak class="mt-1 text-xs text-amber-700">This text changed. Check again.</p>
                                        <div class="mt-2 flex flex-wrap gap-1.5">
                                            <template x-for="r in i.replacements" :key="r">
                                                <button type="button" @click="applyIssue(i, r)" class="rounded-md border border-indigo-200 bg-indigo-50 px-2 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100" x-text="r"></button>
                                            </template>
                                            <button type="button" @click="showIssue(i)" class="rounded-md border border-gray-200 px-2 py-1 text-xs text-gray-600 hover:bg-gray-50">Show</button>
                                            <button type="button" @click="ignoreIssue(i)" class="rounded-md border border-gray-200 px-2 py-1 text-xs text-gray-600 hover:bg-gray-50">Ignore</button>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>
                </aside>
            </div>
        @else
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">The editor is not installed on this server. Run <code>php artisan wordcraft:install</code>.</div>
        @endif
    </div>

    <script>
        function docEditor(cfg) {
            let frameWin = null;
            return {
                ...cfg,
                ready: false, dirty: false, state: 'loading', failed: '', saving: false, versionsOpen: false, versions: [], shareOpen: false,
                pdfTarget: null, pdfBusy: false, pdfMsg: '', full: false, expanded: false, insOpen: false, rrQ: '', rrList: [], rrDone: false, keysOpen: false, grammarOpen: false, gLang: 'en-US', gState: 'idle', gMsg: '', gIssues: [], gBlocks: {},
                timer: null, pending: null, openedName: '', now: Date.now(),
                get statusText() {
                    return ({ loading: 'Loading the editor...', saving: 'Saving...', dirty: 'Unsaved changes', error: 'Could not save, will retry', conflict: 'Not saved: a newer version exists' })[this.state]
                        ?? ('Saved ' + this.when(this.lastSaved) + ' (v' + this.version + ')');
                },
                today() { return new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }); },
                async put(text) {
                    if (!frameWin || !text) return;
                    try { await frameWin.wordcraft.execute('text.insert', { text: String(text) }); } catch (err) { this.failed = 'Could not insert: ' + err.message; }
                },
                async findRequests() {
                    try {
                        const r = await fetch(this.requestsUrl + '?q=' + encodeURIComponent(this.rrQ), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
                        this.rrList = r.ok ? await r.json() : []; this.rrDone = true;
                    } catch (err) { this.rrList = []; this.rrDone = true; }
                },
                toggleFull() {
                    // Leave whichever full-screen mode is on.
                    if (document.fullscreenElement) { document.exitFullscreen(); return; }
                    if (this.expanded) { this.expanded = false; this.full = false; return; }
                    const el = this.$refs.root;
                    // Real browser full screen when allowed; otherwise (embedded or restricted browsers) fill the window instead.
                    const fallback = () => { this.expanded = true; this.full = true; };
                    if (el && el.requestFullscreen) {
                        try { el.requestFullscreen().catch(fallback); } catch (err) { fallback(); }
                        // Some embedded browsers neither grant nor refuse: if nothing happened shortly, fill the window instead.
                        setTimeout(() => { if (!document.fullscreenElement && !this.expanded) fallback(); }, 500);
                    } else fallback();
                },
                keyList() { return [{ label: 'Save now', keys: 'Ctrl+S' }, { label: 'Grammar and spelling panel', keys: 'Alt+Shift+G' }, { label: 'Version history', keys: 'Alt+Shift+H' }, { label: 'Full screen on or off', keys: 'Alt+Shift+F' }, { label: 'This list', keys: 'Alt+Shift+K' }]; },
                onKey(e) {
                    const mod = e.ctrlKey || e.metaKey;
                    if (mod && !e.altKey && !e.shiftKey && e.code === 'KeyS') { e.preventDefault(); if (this.canEdit && this.ready && this.state !== 'saving') this.saveNow(); return; }
                    if (!e.altKey || !e.shiftKey || mod) return;
                    const act = { KeyG: () => this.canEdit && this.openGrammar(), KeyH: () => this.openVersions(), KeyK: () => { this.keysOpen = !this.keysOpen; }, KeyF: () => this.toggleFull() }[e.code];
                    if (act) { e.preventDefault(); act(); }
                },
                init() {
                    window.addEventListener('keydown', (e) => this.onKey(e));
                    document.addEventListener('fullscreenchange', () => { this.full = !!document.fullscreenElement || this.expanded; });
                    window.addEventListener('keydown', (e) => { if (e.key === 'Escape' && this.expanded) { this.expanded = false; this.full = false; } });
                    window.addEventListener('message', (e) => this.onMessage(e));
                    window.addEventListener('beforeunload', (e) => { if (this.dirty && this.canEdit) { e.preventDefault(); e.returnValue = ''; } });
                    setInterval(() => { this.now = Date.now(); }, 30000);
                    // Autosave: while there are unsaved changes, ask the editor to save every 20 seconds.
                    setInterval(() => { if (this.dirty && this.canEdit && this.state !== 'saving' && this.state !== 'conflict') this.requestSave('autosave'); }, 20000);
                },
                onMessage(e) {
                    const frame = this.$refs.frame;
                    if (!frame || e.source !== frame.contentWindow || e.origin !== this.origin || !e.data || typeof e.data.type !== 'string') return;
                    frameWin = frame.contentWindow;
                    const d = e.data;
                    if (d.type === 'wordcraft:ready') {
                        // Same-origin frame: keys pressed while typing inside the document reach our shortcuts too.
                        try { frameWin.addEventListener('keydown', (ev) => this.onKey(ev), true); } catch (err) { /* cross-origin: page-level shortcuts only */ }
                        this.openDocument();
                    }
                    else if (d.type === 'wordcraft:dirty') { this.dirty = !!d.dirty; if (this.dirty && this.state !== 'conflict') this.state = 'dirty'; }
                    else if (d.type === 'wordcraft:save') this.onSave(d);
                    else if (d.type === 'wordcraft:failed') { this.failed = 'The editor could not start in this browser: ' + (d.error || 'WebGL2 or WebGPU is required.'); this.state = 'error'; }
                },
                async openDocument() {
                    try {
                        const r = await fetch(this.fileUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/octet-stream' } });
                        if (!r.ok) throw new Error('HTTP ' + r.status);
                        this.version = parseInt(r.headers.get('X-Document-Version') || this.version, 10);
                        const bytes = await r.arrayBuffer();
                        this.openedName = (this.title || 'Document').replace(/[\\/:*?"<>|]+/g, '_') + '.docx';
                        frameWin.postMessage({ type: 'wordcraft:open', name: this.openedName, bytes }, this.origin, [bytes]);
                        this.ready = true; this.dirty = false; this.state = 'saved';
                    } catch (err) { this.failed = 'The document could not be loaded (' + err.message + '). Reload the page to try again.'; this.state = 'error'; }
                },
                requestSave(kind) {
                    if (!frameWin || !this.canEdit) return;
                    this.pending = kind;
                    try { frameWin.wordcraft.execute('file.save'); } catch (err) { this.pending = null; this.failed = 'Could not ask the editor to save: ' + err.message; }
                },
                saveNow() { this.requestSave('manual'); },
                async onSave(d) {
                    const name = String(d.name || '');
                    // Only the document's own .docx goes to the server. PDF, ODT, PNG and other exports become a download for the person.
                    if (/\.pdf$/i.test(name) && this.pdfTarget) return this.sendPdf(name, d.bytes);
                    if (!/\.docx$/i.test(name)) return this.download(name, d.bytes);
                    // After a conflict nothing more is sent to the server: the person gets their own copy as a file.
                    if (this.state === 'conflict') { this.pending = null; return this.download(name, d.bytes); }
                    if (!this.canEdit) return;
                    const kind = this.pending === 'autosave' ? 'autosave' : 'manual';
                    this.pending = null; this.state = 'saving'; this.failed = '';
                    try {
                        const r = await fetch(this.saveUrl + '?kind=' + kind + '&base=' + this.version, {
                            method: 'POST', credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/octet-stream', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: d.bytes,
                        });
                        const j = await r.json().catch(() => ({}));
                        if (r.status === 409) { this.state = 'conflict'; return; }
                        if (!r.ok) throw new Error(j.message || ('HTTP ' + r.status));
                        this.version = j.version; this.lastSaved = j.saved_at || new Date().toISOString();
                        this.dirty = false; this.state = 'saved';
                        if (this.versionsOpen) this.loadVersions();
                    } catch (err) { this.state = 'error'; this.failed = 'Saving failed: ' + err.message + '. Your work is still open here; it will retry.'; }
                },
                attachPdf(r) {
                    if (!frameWin || this.pdfBusy) return;
                    this.pdfTarget = r; this.pdfBusy = true; this.pdfMsg = 'Making the PDF...';
                    try { frameWin.wordcraft.execute('file.exportPdf'); } catch (err) { this.pdfTarget = null; this.pdfBusy = false; this.pdfMsg = 'Could not make the PDF: ' + err.message; }
                    // If the editor never answers, release the button.
                    setTimeout(() => { if (this.pdfBusy && this.pdfTarget === r) { this.pdfTarget = null; this.pdfBusy = false; this.pdfMsg = 'The editor did not make the PDF. Try again.'; } }, 60000);
                },
                async sendPdf(name, bytes) {
                    const target = this.pdfTarget; this.pdfTarget = null;
                    try {
                        const fd = new FormData();
                        fd.append('research_request_id', target.id);
                        fd.append('pdf', new Blob([bytes], { type: 'application/pdf' }), (this.title || 'Document').replace(/[\/:*?"<>|]+/g, '_') + '.pdf');
                        const r = await fetch(this.pdfUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: fd });
                        const j = await r.json().catch(() => ({}));
                        if (!r.ok) throw new Error(j.message || ('HTTP ' + r.status));
                        this.pdfMsg = 'PDF saved on ' + j.reference + ' as an internal note. The customer cannot see it.';
                    } catch (err) { this.pdfMsg = 'The PDF was not saved: ' + err.message; }
                    this.pdfBusy = false;
                },
                download(name, bytes) {
                    const url = URL.createObjectURL(new Blob([bytes]));
                    const a = document.createElement('a'); a.href = url; a.download = name || 'document'; document.body.appendChild(a); a.click(); a.remove();
                    setTimeout(() => URL.revokeObjectURL(url), 5000);
                },
                async rename() {
                    if (!this.canEdit || !this.title.trim()) return;
                    await fetch(this.renameUrl, { method: 'PATCH', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ title: this.title }) });
                },
                downloadUrl() { return this.versionsUrl.replace(/versions$/, 'versions/' + this.version + '/download'); },
                versionUrl(v, what) { return this.versionsUrl + '/' + v + '/' + what; },
                async openVersions() { this.versionsOpen = !this.versionsOpen; if (this.versionsOpen) { this.grammarOpen = false; await this.loadVersions(); } },
                openGrammar() { this.grammarOpen = !this.grammarOpen; if (this.grammarOpen) { this.versionsOpen = false; if (this.grammarOn && this.gState === 'idle') this.runGrammar(); } },
                async runGrammar() {
                    if (!frameWin) return;
                    this.gState = 'checking'; this.gMsg = ''; this.gIssues = [];
                    try {
                        const info = await frameWin.wordcraft.docInspect();
                        const blocks = (info.blocks || []).filter((b) => b.type === 'paragraph' && b.text && b.text.trim()).map((b) => ({ index: b.index, lead: b.text.length - b.text.trimStart().length, text: b.text.trim() }));
                        // The server trims whitespace from what it receives, so send it already trimmed and add the removed lead back to each offset.
                        const lead = Object.fromEntries(blocks.map((b) => [b.index, b.lead]));
                        this.gBlocks = Object.fromEntries((info.blocks || []).map((b) => [b.index, b.text || '']));
                        const r = await fetch(this.grammarUrl, {
                            method: 'POST', credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ language: this.gLang, blocks: blocks.map(({ index, text }) => ({ index, text })) }),
                        });
                        const j = await r.json().catch(() => ({}));
                        if (!r.ok) { this.gMsg = j.message || ('The check failed (HTTP ' + r.status + ').'); this.gState = 'idle'; return; }
                        this.gIssues = j.issues.map((x, n) => ({ ...x, offset: x.offset + (lead[x.block] || 0), id: n, stale: false, flagged: (this.gBlocks[x.block] || '').substr(x.offset + (lead[x.block] || 0), x.length) }));
                        this.gState = 'done';
                    } catch (err) { this.gMsg = 'The check failed: ' + err.message; this.gState = 'idle'; }
                },
                async rangeFor(i) {
                    // The text may have changed since the check: only act when the flagged words are still exactly there.
                    const info = await frameWin.wordcraft.docInspect();
                    const b = (info.blocks || []).find((x) => x.index === i.block);
                    if (!b || (b.text || '').substr(i.offset, i.length) !== i.flagged) { i.stale = true; return null; }
                    return { anchor: { story: 'body', path: [i.block], off: i.offset }, focus: { story: 'body', path: [i.block], off: i.offset + i.length } };
                },
                async showIssue(i) { const r = await this.rangeFor(i); if (r) await frameWin.wordcraft.execute('select.range', r); },
                async applyIssue(i, replacement) {
                    const r = await this.rangeFor(i);
                    if (!r) return;
                    await frameWin.wordcraft.execute('select.range', r);
                    await frameWin.wordcraft.execute('text.insert', { text: replacement });
                    // Later problems in the same paragraph moved by the difference in length.
                    const delta = replacement.length - i.length;
                    this.gIssues.forEach((o) => { if (o.block === i.block && o.offset > i.offset) o.offset += delta; });
                    this.gIssues = this.gIssues.filter((o) => o.id !== i.id);
                },
                ignoreIssue(i) { this.gIssues = this.gIssues.filter((o) => o.id !== i.id); },
                async loadVersions() { const r = await fetch(this.versionsUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } }); if (r.ok) this.versions = await r.json(); },
                kindLabel(k) { return ({ create: 'Created', upload: 'Uploaded', autosave: 'Autosaved', manual: 'Saved', restore: 'Restored' })[k] || k; },
                when(iso) {
                    if (!iso) return 'never';
                    const s = Math.max(0, Math.round((this.now - new Date(iso).getTime()) / 1000));
                    if (s < 60) return 'just now'; if (s < 3600) return Math.floor(s / 60) + ' min ago'; if (s < 86400) return Math.floor(s / 3600) + ' h ago';
                    return new Date(iso).toLocaleString();
                },
            };
        }
    </script>
</x-layouts.admin>
