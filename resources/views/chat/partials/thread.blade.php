@props(['conversation', 'payload', 'isAdmin', 'sendUrl', 'fetchUrl', 'otherOnline' => false, 'placeholder' => null])

@php
    // Team chat shares this thread but has no replies.
    $canReply = $conversation instanceof \App\Models\Conversation && app(\App\Services\ChatService::class)->repliesAvailable();
@endphp

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('chatThread', (conversationId, viewer, sendUrl, fetchUrl, otherOnline) => ({
            conversationId: conversationId,
            messages: (window.__chatThread && window.__chatThread[conversationId]) || [],
            viewer: viewer,
            draft: '',
            recording: false,
            rec: null,
            sendUrl: sendUrl,
            fetchUrl: fetchUrl,
            otherOnline: otherOnline,
            handler: ((window.__chatMeta || {})[conversationId] || {}).handler || null,
            attended: !!((window.__chatMeta || {})[conversationId] || {}).attended,
            editingId: null,
            editDraft: '',
            copiedId: null,
            canReply: @js($canReply),
            replying: null,
            swipe: null,
            startReply(m) {
                if (!this.canReply || m.deleted) return;
                const text = { image: 'Photo', video: 'Video', audio: 'Voice note' }[m.type] || (m.body || '').slice(0, 120);
                const name = m.mine ? 'You' : @js($isAdmin ? ($conversation->user->name ?? 'Customer') : 'Support');
                this.replying = { id: m.id, name, text };
                this.$refs.composer.focus();
            },
            // Slide a message sideways to answer it, as in WhatsApp.
            swipeStart(e, m) {
                if (!this.canReply || m.deleted || this.editingId === m.id || e.touches.length !== 1 || e.target.closest('audio,video,textarea,input')) return;
                this.swipe = { id: m.id, x: e.touches[0].clientX, y: e.touches[0].clientY, dx: 0, on: false };
            },
            swipeMove(e) {
                const s = this.swipe;
                if (!s) return;
                const dx = e.touches[0].clientX - s.x;
                const dy = e.touches[0].clientY - s.y;
                if (!s.on) {
                    if (Math.abs(dx) < 10 && Math.abs(dy) < 10) return;
                    if (Math.abs(dy) >= Math.abs(dx)) { this.swipe = null; return; }
                    s.on = true;
                }
                s.dx = Math.max(-72, Math.min(72, dx));
            },
            swipeEnd(m) {
                const far = this.swipe && this.swipe.id === m.id && Math.abs(this.swipe.dx) >= 48;
                this.swipe = null;
                if (far) this.startReply(m);
            },
            swipeStyle(m) {
                const dx = this.swipe && this.swipe.id === m.id ? this.swipe.dx : 0;
                return 'touch-action: pan-y; transform: translateX(' + dx + 'px); transition: transform ' + (dx ? '0s' : '.15s');
            },
            // A quoted message that was deleted after this page loaded must not keep showing its text.
            quoteText(m) {
                const target = this.messages.find((x) => x.id === m.replyTo.id);
                return target && target.deleted ? target.body : m.replyTo.text;
            },
            showQuoted(id) {
                const el = document.getElementById('chat-msg-' + id);
                if (!el) return;
                el.scrollIntoView({ block: 'center', behavior: 'smooth' });
                el.animate([{ opacity: 0.3 }, { opacity: 1 }], { duration: 900 });
            },
            // Message text as safe HTML, with web links and email addresses
            // made clickable. Our own pages open here; other sites in a new tab.
            linkify(text) {
                const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                const unesc = (s) => s.replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
                const home = window.location.origin;
                return esc(text || '').replace(
                    /\b(https?:\/\/[^\s<]+|www\.[^\s<]+)|\b([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})\b/gi,
                    (match, link, email) => {
                        if (email) {
                            return '<a href="mailto:' + email + '" class="underline underline-offset-2 break-all">' + email + '</a>';
                        }
                        const tail = (link.match(/(?:[.,!?;:)\]]|&quot;|&#39;)+$/) || [''])[0];
                        const shown = link.slice(0, link.length - tail.length);
                        const url = unesc(/^www\./i.test(shown) ? 'https://' + shown : shown);
                        const own = url === home || url.startsWith(home + '/');
                        return '<a href="' + esc(url) + '"' + (own ? '' : ' target="_blank" rel="noopener noreferrer"')
                            + ' class="underline underline-offset-2 break-all">' + shown + '</a>' + tail;
                    },
                );
            },
            async copyMessage(m) {
                const text = m.body || '';
                try {
                    await navigator.clipboard.writeText(text);
                } catch (e) {
                    const t = document.createElement('textarea');
                    t.value = text;
                    document.body.appendChild(t);
                    t.select();
                    document.execCommand('copy');
                    t.remove();
                }
                this.copiedId = m.id;
                setTimeout(() => { if (this.copiedId === m.id) this.copiedId = null; }, 1500);
            },
            startEdit(m) {
                this.editingId = m.id;
                this.editDraft = m.body;
            },
            cancelEdit() {
                this.editingId = null;
                this.editDraft = '';
            },
            async saveEdit(m) {
                const body = (this.editDraft || '').trim();
                if (!body) return;
                try {
                    const res = await fetch(this.sendUrl + '/' + m.id, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json' },
                        body: new URLSearchParams({ _token: '{{ csrf_token() }}', body }).toString(),
                    });
                    const data = await res.json();
                    if (res.ok && data.message) {
                        const i = this.messages.findIndex((x) => x.id === m.id);
                        if (i !== -1) this.messages[i] = data.message;
                    } else if (!res.ok) {
                        alert(data.message || 'Could not edit this message.');
                    }
                } catch (e) {}
                this.cancelEdit();
            },
            async deleteMessage(m) {
                if (!confirm('Delete this message?')) return;
                try {
                    const res = await fetch(this.sendUrl + '/' + m.id, {
                        method: 'DELETE',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json' },
                        body: new URLSearchParams({ _token: '{{ csrf_token() }}' }).toString(),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.message) {
                        const i = this.messages.findIndex((x) => x.id === m.id);
                        if (i !== -1) this.messages[i] = data.message;
                    } else {
                        alert(data.message || 'This message can no longer be deleted. It is kept as a record.');
                        m.deletable = false;
                    }
                } catch (e) {
                    alert('Could not delete this message. Please refresh the page.');
                }
            },
            init() {
                this.scrollBottom();
                // Open conversation: look every 3 s while the person is active, every 12 s when idle, at once when the tab returns.
                window.__lastAct = window.__lastAct || Date.now();
                ['pointerdown', 'keydown', 'mousemove', 'touchstart', 'scroll'].forEach((e) => window.addEventListener(e, () => { window.__lastAct = Date.now(); }, { passive: true }));
                const tick = () => setTimeout(() => { if (!document.hidden) this.poll(); tick(); }, Date.now() - window.__lastAct < 60000 ? 3000 : 12000);
                tick();
                document.addEventListener('visibilitychange', () => { if (!document.hidden) this.poll(); });
            },
            scrollBottom() {
                this.$nextTick(() => {
                    const el = this.$refs.scroller;
                    if (el) el.scrollTop = el.scrollHeight;
                });
            },
            async poll() {
                const last = this.messages.length ? this.messages[this.messages.length - 1].id : 0;
                try {
                    const res = await fetch(this.fetchUrl + '?after=' + last, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json();
                    if (typeof data.otherOnline === 'boolean') {
                        this.otherOnline = data.otherOnline;
                    }
                    if ('handler' in data) { this.handler = data.handler; }
                    if ('attended' in data) { this.attended = !!data.attended; }
                    if (data.messages && data.messages.length) {
                        this.messages = this.messages.concat(data.messages);
                        this.scrollBottom();
                    }
                } catch (e) {}
            },
            async sendText() {
                const body = (this.draft || '').trim();
                if (!body) return;
                const quoted = this.replying;
                this.draft = '';
                this.replying = null;
                const fd = new URLSearchParams();
                fd.append('_token', '{{ csrf_token() }}');
                fd.append('type', 'text');
                fd.append('body', body);
                if (quoted) fd.append('reply_to_id', quoted.id);
                await this.post(fd, true);
            },
            attachMedia(ev) {
                const f = ev.target.files[0];
                ev.target.value = '';
                if (!f) return;
                this.sendFile(f, f.type.startsWith('video/') ? 'video' : 'image');
            },
            attachAudio(ev) {
                const f = ev.target.files[0];
                ev.target.value = '';
                if (f) this.sendFile(f, 'audio');
            },
            async sendFile(file, type) {
                const fd = new FormData();
                fd.append('_token', '{{ csrf_token() }}');
                fd.append('type', type);
                fd.append('file', file);
                if (this.replying) fd.append('reply_to_id', this.replying.id);
                this.replying = null;
                await this.post(fd, false);
            },
            async post(data, urlEncoded) {
                try {
                    const res = await fetch(this.sendUrl, {
                        method: 'POST',
                        headers: urlEncoded ? { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'Accept': 'application/json' } : { 'Accept': 'application/json' },
                        body: urlEncoded ? data.toString() : data,
                    });
                    const result = await res.json();
                    if (res.status === 409 && result.conflict) {
                        // Someone else is serving this customer: only go on if the person confirms.
                        if (confirm(result.message + '\n\nSend anyway and take over this conversation?')) {
                            data.append('takeover', '1');
                            return this.post(data, urlEncoded);
                        }
                        if (urlEncoded && data.get('body')) { this.draft = data.get('body'); }
                        return;
                    }
                    if (result.message) {
                        this.messages.push(result.message);
                        this.scrollBottom();
                    }
                } catch (e) {}
            },
            async toggleRecord() {
                if (this.recording) {
                    this.rec.stop();
                    this.recording = false;
                    return;
                }
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    const rec = new MediaRecorder(stream);
                    const chunks = [];
                    rec.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
                    rec.onstop = () => {
                        stream.getTracks().forEach((t) => t.stop());
                        const type = rec.mimeType || 'audio/webm';
                        const ext = (type.split('/')[1] || 'webm').replace(';codecs=.*', '').split(';')[0];
                        const blob = new Blob(chunks, { type });
                        this.sendFile(new File([blob], 'voice.' + ext, { type }), 'audio');
                    };
                    rec.start();
                    this.rec = rec;
                    this.recording = true;
                } catch (e) {
                    alert('Microphone is not available.');
                }
            },
        }));
    });
</script>

<div class="flex min-h-0 flex-1 flex-col">
        <div x-ref="scroller" class="min-h-0 flex-1 space-y-3 overflow-y-auto rounded-lg bg-gray-50 p-3" style="overflow-x: hidden">
        <template x-for="m in messages" :key="m.id">
            <div class="flex flex-col" :class="m.fromAdmin === viewer ? 'items-end' : 'items-start'" :id="'chat-msg-' + m.id"
                :style="swipeStyle(m)" @touchstart.passive="swipeStart($event, m)" @touchmove.passive="swipeMove($event)" @touchend="swipeEnd(m)" @touchcancel="swipe = null">
                <p x-show="m.sender" x-text="m.sender" class="mb-0.5 px-1 text-[11px] font-medium text-gray-500"></p>
                <div class="max-w-[80%] rounded-2xl px-3 py-2 text-sm"
                    :class="[m.fromAdmin === viewer ? 'rounded-br-sm bg-indigo-600 text-white' : 'rounded-bl-sm border border-gray-200 bg-white text-gray-900', m.deleted ? 'opacity-70' : '']">
                    <template x-if="m.deleted">
                        <p class="italic" :class="m.fromAdmin === viewer ? 'text-indigo-100' : 'text-gray-400'">This message was deleted</p>
                    </template>
                    <template x-if="!m.deleted && editingId === m.id">
                        <div class="min-w-[14rem]">
                            <textarea x-model="editDraft" rows="2" class="w-full rounded-md border-0 p-1.5 text-sm text-gray-900 focus:ring-1 focus:ring-indigo-500" @keydown.enter.prevent="saveEdit(m)"></textarea>
                            <div class="mt-1 flex justify-end gap-2 text-xs">
                                <button type="button" class="opacity-80 hover:opacity-100" :class="m.fromAdmin === viewer ? 'text-white' : 'text-gray-500'" @click="cancelEdit()">Cancel</button>
                                <button type="button" class="font-semibold opacity-90 hover:opacity-100" :class="m.fromAdmin === viewer ? 'text-white' : 'text-indigo-600'" @click="saveEdit(m)">Save</button>
                            </div>
                        </div>
                    </template>
                    <template x-if="!m.deleted && editingId !== m.id">
                        <div>
                            <template x-if="m.replyTo">
                                <button type="button" @click="showQuoted(m.replyTo.id)" class="mb-1.5 block w-full rounded-md px-2 py-1 text-left text-xs"
                                    :class="m.fromAdmin === viewer ? 'bg-white/15 text-white' : 'bg-gray-100 text-gray-700'" style="border-left: 3px solid currentColor">
                                    <span class="block font-semibold" x-text="m.replyTo.name"></span>
                                    <span class="block break-words opacity-80" x-text="quoteText(m)"></span>
                                </button>
                            </template>
                            <template x-if="m.type === 'text'">
                                <p class="whitespace-pre-wrap break-words" x-html="linkify(m.body)"></p>
                            </template>
                            <template x-if="m.type === 'image'">
                                <a :href="m.file" target="_blank" class="block">
                                    <img :src="m.file" :alt="m.filename" class="max-h-64 rounded-lg object-cover">
                                </a>
                            </template>
                            <template x-if="m.type === 'video'">
                                <video :src="m.file" controls :title="m.filename" class="max-h-64 rounded-lg"></video>
                            </template>
                            <template x-if="m.type === 'audio'">
                                <div class="flex items-center gap-2">
                                    <audio :src="m.file" controls class="h-9 w-56" :title="m.filename"></audio>
                                </div>
                            </template>
                        </div>
                    </template>
                    <p class="mt-1 text-right text-[10px] leading-none opacity-60">
                        <span x-show="m.auto">auto-reply &middot; </span><span x-show="m.edited && !m.deleted">edited &middot; </span><span x-text="m.time"></span>
                    </p>
                </div>
                <div class="mt-0.5 flex items-center gap-1 px-1" x-show="!m.deleted && editingId !== m.id">
                    <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-indigo-600" x-show="canReply" @click="startReply(m)" title="Reply" aria-label="Reply">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 15L3 9m0 0l6-6M3 9h12a6 6 0 010 12h-3" />
                        </svg>
                    </button>
                    <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-indigo-600" x-show="m.type === 'text' && m.body" @click="copyMessage(m)" title="Copy message">
                        <svg x-show="copiedId !== m.id" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 01-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 011.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 00-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 01-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 00-3.375-3.375h-1.5a1.125 1.125 0 01-1.125-1.125v-1.5a3.375 3.375 0 00-3.375-3.375H9.75" />
                        </svg>
                        <span x-show="copiedId === m.id" x-cloak class="text-[10px] font-medium text-gray-700">Copied</span>
                    </button>
                    <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-indigo-600" x-show="m.editable" @click="startEdit(m)" title="Edit">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 15v3.75A2.25 2.25 0 0117.25 21H6.75A2.25 2.25 0 014.5 18.75V8.25A2.25 2.25 0 016.75 6H10.5" />
                        </svg>
                    </button>
                    <button type="button" class="rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-red-600" x-show="m.deletable" @click="deleteMessage(m)" title="Delete">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                        </svg>
                    </button>
                </div>
            </div>
        </template>
    </div>

    @if ($isAdmin)
        <div x-show="handler" x-cloak class="shrink-0 border-t border-gray-100 pt-2">
            <p class="rounded-lg px-3 py-2 text-xs font-medium"
               :class="handler && handler.mine ? 'bg-gray-100 text-gray-700' : 'border border-gray-300 bg-gray-100 text-gray-900'">
                <template x-if="handler && handler.mine"><span>You are serving this customer (since <span x-text="handler.since"></span>).</span></template>
                <template x-if="handler && !handler.mine"><span><strong x-text="handler.name"></strong> is serving this customer (since <span x-text="handler.since"></span>). Please do not interrupt the conversation.</span></template>
            </p>
        </div>
    @else
        <div x-show="attended" x-cloak class="shrink-0 border-t border-gray-100 pt-2">
            <p class="rounded-lg bg-gray-100 px-3 py-2 text-xs font-medium text-gray-700">A support agent is attending to you now.</p>
        </div>
    @endif

    <template x-if="replying">
        <div class="flex shrink-0 items-center gap-2 border-t border-gray-100 pt-2">
            <div class="min-w-0 flex-1 rounded-md bg-gray-100 px-3 py-1.5 text-xs text-gray-700" style="border-left: 3px solid currentColor">
                <p class="font-semibold text-gray-900">Replying to <span x-text="replying.name"></span></p>
                <p class="truncate" x-text="replying.text"></p>
            </div>
            <button type="button" @click="replying = null" class="rounded p-2 text-gray-500 hover:bg-gray-100" title="Cancel reply" aria-label="Cancel reply">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
        </div>
    </template>

    <div class="flex shrink-0 items-end gap-2 border-t border-gray-100 bg-white/90 pb-2 pt-3 backdrop-blur">
        <label class="cursor-pointer rounded-lg p-2 text-gray-500 hover:bg-gray-100 hover:text-indigo-600" title="Attach image / video">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18.375 12.739l-7.693 7.693a4.5 4.5 0 01-6.364-6.364l10.94-10.94A3 3 0 1119.5 7.372L8.552 18.32m.009-.01l-.01.01m5.699-9.941l-7.81 7.81a1.5 1.5 0 002.112 2.13" />
            </svg>
            <input type="file" accept="image/*,video/*" class="hidden" @change="attachMedia($event)">
        </label>
        <label class="cursor-pointer rounded-lg p-2 text-gray-500 hover:bg-gray-100 hover:text-indigo-600" title="Attach audio">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z" />
            </svg>
            <input type="file" accept="audio/*" class="hidden" @change="attachAudio($event)">
        </label>
        <button type="button" @click="toggleRecord()"
            class="rounded-lg p-2 text-gray-500 hover:bg-gray-100"
            :class="recording ? 'bg-red-100 text-red-600' : 'hover:text-indigo-600'" title="Record voice note">
            <template x-if="!recording">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z" />
                </svg>
            </template>
            <template x-if="recording">
                <span class="text-xs font-semibold text-red-600">Stop</span>
            </template>
        </button>
        <textarea x-model="draft" x-ref="composer" @keydown.escape="replying = null" rows="1" class="mbui-input flex-1 resize-none" placeholder="{{ $placeholder ?? ($isAdmin ? 'Reply to ' . $conversation->user->name . '...' : 'Type a message...') }}" @keydown.enter.prevent="sendText()"></textarea>
        <button type="button" @click="sendText()" class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">
            Send
        </button>
    </div>
</div>

<script>window.__chatThread = window.__chatThread || {}; window.__chatThread[{{ $conversation->id }}] = @json($payload);
window.__chatMeta = window.__chatMeta || {};@if ($conversation instanceof \App\Models\Conversation) window.__chatMeta[{{ $conversation->id }}] = @json(app(\App\Services\ChatService::class)->presence($conversation, (bool) $isAdmin));@endif</script>