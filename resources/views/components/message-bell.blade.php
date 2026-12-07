{{-- Top-bar messages: envelope with the unread count. A new message also drops a banner at the top, so nobody has to open the inbox to notice it. --}}
@php $inbox = auth()->user()->is_admin ? route('admin.chat.index') : route('user.chat.index'); @endphp
<div class="relative" @click.outside="open = false"
    x-data="{
        open: false, count: 0, items: [], banner: null, seen: null, timer: null, busy: false,
        async load() {
            if (this.busy || document.hidden) return;
            this.busy = true;
            try {
                const r = await fetch(@js(route('messages.bell')), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                if (!r.ok) return;
                const d = await r.json();
                this.count = d.count; this.items = d.items;
                const newest = d.items[0];
                if (this.seen !== null && newest && newest.id > this.seen) {
                    this.banner = newest; clearTimeout(this.timer); this.timer = setTimeout(() => this.banner = null, 9000);
                }
                this.seen = Math.max(this.seen ?? 0, newest ? newest.id : 0);
            } catch (e) {} finally { this.busy = false; }
        }
    }"
    x-init="
        window.__lastAct = Date.now();
        ['pointerdown', 'keydown', 'mousemove', 'touchstart', 'scroll'].forEach((e) => window.addEventListener(e, () => { window.__lastAct = Date.now(); }, { passive: true }));
        // Every 5 s while someone is using the page, every 20 s when idle, and a check the moment the tab comes back.
        const tick = () => setTimeout(() => { load(); tick(); }, Date.now() - window.__lastAct < 60000 ? 5000 : 20000);
        load(); tick();
        document.addEventListener('visibilitychange', () => load())">

    <button type="button" @click="open = !open" class="relative p-2 rounded-lg text-gray-600 hover:bg-gray-100" aria-label="Messages">
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0v.243a2.25 2.25 0 01-1.07 1.916l-7.5 4.615a2.25 2.25 0 01-2.36 0L3.32 8.91a2.25 2.25 0 01-1.07-1.916V6.75" />
        </svg>
        <span x-show="count > 0" x-cloak x-text="count > 99 ? '99+' : count"
            class="absolute -top-0.5 -right-0.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-indigo-600 px-1.5 text-xs font-semibold text-white"></span>
    </button>

    <div x-show="open" x-transition x-cloak class="absolute right-0 z-50 mt-2 w-80 max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg">
        <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
            <p class="text-sm font-semibold text-gray-900">Messages</p>
            <a href="{{ $inbox }}" class="text-xs font-medium text-indigo-600 hover:text-indigo-800">Open inbox</a>
        </div>
        <div class="max-h-80 divide-y divide-gray-100 overflow-y-auto">
            <template x-for="m in items" :key="m.id">
                <a :href="m.url" class="block px-4 py-3 hover:bg-gray-50">
                    <p class="text-sm font-medium text-gray-900" x-text="m.who"></p>
                    <p class="mt-0.5 truncate text-sm text-gray-600" x-text="m.text"></p>
                    <p class="mt-0.5 text-xs text-gray-400" x-text="m.when"></p>
                </a>
            </template>
            <div x-show="items.length === 0" class="px-4 py-8 text-center text-sm text-gray-500">No new messages.</div>
        </div>
    </div>

    <template x-teleport="body">
        <div x-show="banner" x-cloak x-transition.opacity.duration.200ms class="pointer-events-none fixed inset-x-0 top-3 z-[60] flex justify-center px-3">
            <a :href="banner && banner.url" class="pointer-events-auto flex w-full max-w-md items-start gap-3 rounded-xl bg-white p-3 shadow-lg ring-1 ring-gray-200">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-indigo-600 text-white">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 01-2.25 2.25h-15a2.25 2.25 0 01-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25m19.5 0l-9.75 6-9.75-6" /></svg>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-gray-900" x-text="banner && banner.who"></span>
                    <span class="block truncate text-sm text-gray-600" x-text="banner && banner.text"></span>
                </span>
                <button type="button" class="p-1 text-gray-400 hover:text-gray-600" @click.prevent.stop="banner = null" aria-label="Dismiss">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </a>
        </div>
    </template>
</div>
