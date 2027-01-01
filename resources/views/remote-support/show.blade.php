<x-layouts.public title="Remote support">

    <section class="mbui-container flex min-h-[70vh] items-center justify-center py-12">
        <div class="w-full max-w-2xl">
            <div class="mbui-card p-6 sm:p-8">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h1 class="mbui-title">Remote support</h1>
                        <p class="mt-1 text-sm text-gray-500">Requested by {{ $session->admin?->name ?? config('app.name', 'MbunieEduHub') }}.</p>
                    </div>
                    <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-semibold ring-1 ring-inset {{ $session->statusClasses() }}">
                        {{ $session->statusLabel() }}
                    </span>
                </div>

                @if (session('status'))
                    <div class="mt-5 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('status') }}</div>
                @endif

                @if ($errors->any())
                    <div class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                        {{ $errors->first() }}
                    </div>
                @endif

                <div class="mt-5 flex flex-wrap items-center gap-3 text-sm">
                    <span class="text-gray-500">Session code</span>
                    <span class="rounded-lg bg-gray-900 px-3 py-1 font-mono text-base font-bold tracking-[0.2em] text-white">{{ $session->code }}</span>
                    @if ($session->expires_at && $session->isOpen())
                        <span class="text-gray-500">Expires {{ $session->expires_at->format('H:i') }}</span>
                    @endif
                </div>

                @if ($session->status === 'ended')
                    <div class="mt-6 rounded-lg bg-gray-50 px-4 py-4 text-sm text-gray-700">
                        This remote support session has ended. Thank you.
                    </div>
                    <p class="mt-3 text-sm font-semibold text-gray-800">If the support app is still open on your computer, close it now to disconnect.</p>
                    <p data-device="mac" class="mt-2 text-sm font-semibold text-gray-800" hidden>On a Mac, remove the support app now: open Uninstall.command from the downloaded zip file.</p>
                    <a href="{{ route('user.chat.index') }}" class="mt-5 inline-flex rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Back to messages</a>
                @elseif ($session->status === 'expired' || $session->hasExpired())
                    <div class="mt-6 rounded-lg bg-red-50 px-4 py-4 text-sm text-red-800">
                        This request has expired. Ask support to send a new one.
                    </div>
                    <p class="mt-3 text-sm font-semibold text-gray-800">If the support app is still open on your computer, close it now to disconnect.</p>
                    <p data-device="mac" class="mt-2 text-sm font-semibold text-gray-800" hidden>On a Mac, remove the support app now: open Uninstall.command from the downloaded zip file.</p>
                    <a href="{{ route('user.chat.index') }}" class="mt-5 inline-flex rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Back to messages</a>
                @elseif ($session->status === 'pending')
                    <div class="mt-6 space-y-3 text-sm text-gray-600">
                        <p>If you allow, the support agent can see your screen and control your mouse and keyboard until you close the support app.</p>
                        <p>To stop at any time, close the support app on your computer. The request expires automatically, and every step is recorded.</p>
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Only continue if you asked for help and you recognise this support session. Never allow a stranger.</p>
                    </div>

                    <p data-device="phone" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" hidden>Remote control works only on a Windows or Mac computer. The support agent cannot control a phone or tablet. Open this page on your computer, or tell the agent in chat.</p>
                    <p data-device="mac" class="mt-4 rounded-lg border border-gray-300 bg-gray-50 px-4 py-3 text-sm text-gray-700" hidden>On a Mac the support app stays installed until you remove it. Remove it when support is finished.</p>

                    <form method="POST" action="{{ route('remote-support.allow', $session->token) }}" class="mt-6">
                        @csrf
                        <label class="flex items-start gap-2 text-sm text-gray-700">
                            <input type="checkbox" name="consent" value="1" required class="mt-0.5 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                            <span>I allow the support agent to see my screen and control my mouse and keyboard for this session.</span>
                        </label>
                        <div class="mt-5 flex flex-wrap gap-3">
                            <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500">Allow remote support</button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('remote-support.end', $session->token) }}" class="mt-3">
                        @csrf
                        <button type="submit" class="text-xs font-semibold text-gray-500 underline hover:text-gray-700">Decline and close this request</button>
                    </form>
                @elseif ($session->status === 'allowed')
                    <div class="mt-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
                        Remote support is allowed. Keep this page open while the agent helps you.
                    </div>

                    @if ($engineReady)
                        <div data-device="windows" class="mt-6 space-y-3">
                            <a href="{{ config('remote_support.assistant_url') }}" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-2 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                Download the support app
                            </a>
                            <ol class="list-decimal space-y-1 pl-5 text-sm text-gray-600">
                                <li>Download and open the support app on this computer.</li>
                                <li>Click Yes when it asks to allow remote support.</li>
                                <li>Keep this page open and tell the agent your session code above.</li>
                            </ol>
                            <p class="rounded-lg border border-gray-300 bg-gray-50 px-4 py-3 text-sm font-semibold text-gray-800">To disconnect, close the support app on your computer. The End session now button closes this request, but it does not close the app.</p>
                        </div>

                        @if (config('remote_support.mac_url'))
                            <div data-device="mac" class="mt-6 space-y-3">
                                <a href="{{ config('remote_support.mac_url') }}" rel="noopener"
                                   class="inline-flex items-center gap-2 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-semibold text-white hover:bg-gray-700">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                    Download the support app for Mac
                                </a>
                                <ol class="list-decimal space-y-1 pl-5 text-sm text-gray-600">
                                    <li>Open the downloaded zip file, then open MeshAgent.pkg and follow the steps. Your Mac asks for your password.</li>
                                    <li>If your Mac says it cannot check the app, open System Settings, Privacy &amp; Security, and press Open Anyway.</li>
                                    <li>In System Settings, Privacy &amp; Security, turn on meshagent under Accessibility and under Screen Recording.</li>
                                    <li>Keep this page open and tell the agent your session code above.</li>
                                </ol>
                                <p class="rounded-lg border border-gray-300 bg-gray-50 px-4 py-3 text-sm font-semibold text-gray-800">The support app stays on your Mac, even after a restart, until you remove it. When support is finished, open Uninstall.command from the same zip file.</p>
                            </div>
                        @else
                            <p data-device="mac" class="mt-6 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">The Mac support app is not available right now. Tell the agent in chat.</p>
                        @endif

                        <p data-device="phone" class="mt-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" hidden>Remote control works only on a Windows or Mac computer. The support agent cannot control a phone or tablet. Open this page on your computer, or tell the agent in chat.</p>
                    @else
                        <div class="mt-6 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            Thank you. The support agent has been notified and will connect shortly. Keep this page open.
                        </div>
                    @endif

                    <form method="POST" action="{{ route('remote-support.end', $session->token) }}" class="mt-6">
                        @csrf
                        <button type="submit" class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">End session now</button>
                    </form>
                @endif
            </div>

            <p class="mt-4 text-center text-xs text-gray-400">
                Remote support is only started after you allow it. Every session is logged. The request closes automatically; close the support app to disconnect.
            </p>
        </div>
    </section>

    <script>
        (function () {
            var ua = navigator.userAgent, touch = navigator.maxTouchPoints || 0, device = 'phone';
            // Phones and tablets often ask for the "desktop site", so touch decides for Mac and Linux names.
            if (/Android|iPhone|iPad|iPod|Mobile/i.test(ua)) { device = 'phone'; }
            else if (/Windows/i.test(ua)) { device = 'windows'; }
            else if (/Macintosh/i.test(ua) && touch < 2) { device = 'mac'; }
            document.querySelectorAll('[data-device]').forEach(function (el) { el.hidden = el.dataset.device !== device; });
        })();
    </script>

</x-layouts.public>
