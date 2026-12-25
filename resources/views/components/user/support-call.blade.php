{{-- Rings the customer when staff call them from the support chat. --}}
<div x-data="supportCall(@js(route('user.support-call.ringing')), @js(route('user.support-call.stop')))" x-cloak>
    <template x-if="url">
    <div style="position:fixed;inset:0;z-index:100;display:flex;align-items:center;justify-content:center;background:rgba(17,24,39,.7);padding:16px;"
        role="alertdialog" aria-label="Incoming call from Support Hub">
        <div style="background:#fff;border-radius:16px;padding:28px;width:100%;max-width:340px;text-align:center;">
            <svg style="width:48px;height:48px;margin:0 auto;color:#111827;" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" /></svg>
            <p style="margin-top:14px;font-size:20px;font-weight:700;color:#111827;">Support Hub</p>
            <p style="margin-top:4px;font-size:14px;color:#6b7280;">is calling you</p>
            <div style="margin-top:22px;display:flex;gap:10px;justify-content:center;">
                <button type="button" @click="decline()" style="border-radius:999px;background:#dc2626;color:#fff;padding:10px 22px;font-size:14px;font-weight:600;">Decline</button>
                <button type="button" @click="answer()" style="border-radius:999px;background:#15803d;color:#fff;padding:10px 22px;font-size:14px;font-weight:600;">Answer</button>
            </div>
        </div>
    </div>
    </template>
</div>

<script>
    function supportCall(pollUrl, stopUrl) {
        return {
            url: null,
            ignored: null,
            beeper: null,
            audio: null,

            init() {
                this.check();
                setInterval(() => this.check(), 10000);
            },

            async check() {
                try {
                    const res = await fetch(pollUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (!res.ok) return;
                    const url = (await res.json()).join_url;
                    this.url = url && url !== this.ignored ? url : null;
                    if (!url) this.ignored = null;
                    this.url ? this.ring() : this.quiet();
                } catch (e) {}
            },

            ring() {
                if (this.beeper) return;
                const beep = () => {
                    try {
                        this.audio = this.audio || new (window.AudioContext || window.webkitAudioContext)();
                        const tone = this.audio.createOscillator();
                        const gain = this.audio.createGain();
                        gain.gain.value = 0.15;
                        tone.frequency.value = 520;
                        tone.connect(gain).connect(this.audio.destination);
                        tone.start();
                        tone.stop(this.audio.currentTime + 0.6);
                    } catch (e) {}
                };
                beep();
                this.beeper = setInterval(beep, 1600);
            },

            quiet() {
                clearInterval(this.beeper);
                this.beeper = null;
            },

            stop() {
                this.quiet();
                return fetch(stopUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    keepalive: true,
                }).catch(() => {});
            },

            decline() {
                this.ignored = this.url;
                this.url = null;
                this.stop();
            },

            answer() {
                const url = this.url;
                this.stop();
                window.location.href = url;
            },
        };
    }
</script>
