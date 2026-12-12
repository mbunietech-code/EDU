{{-- Side panel: lg = 25rem right column (during a call on desktop it slides in over the
     video from the right edge); below lg = full-screen sheet. Sections are an icon rail on its left edge. --}}
<aside x-show="panelVisible" x-cloak x-ref="panel"
    x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
    x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
    @mouseenter="panelHover = true; showPanel()" @mouseleave="onPanelLeave()"
    class="fixed inset-0 z-40 flex overflow-hidden bg-gray-900 lg:w-[25rem] lg:shrink-0 lg:border-l lg:border-gray-800"
    :class="autoHide ? 'lg:absolute lg:inset-y-0 lg:left-auto lg:right-0 lg:z-40 lg:shadow-2xl' : 'lg:static lg:inset-auto lg:z-auto'"
    aria-label="Class chat, questions and people"
    :role="isLg ? null : 'dialog'" :aria-modal="isLg ? null : 'true'">

    {{-- Sections as an icon rail down the left edge; the name shows on hover / keyboard focus and in the header. --}}
    @php
        $tabs = [
            'chat' => ['Chat', 'chat'],
            'cameras' => ['Cameras', 'camera'],
            'qa' => ['Questions (Q&A)', 'question'],
            'polls' => ['Polls & quizzes', 'chart'],
            'people' => ['People', 'users'],
        ] + ($isManager ? ['rooms' => ['Breakout rooms', 'rooms']] : []) + [
            'info' => ['Class info', 'info'],
        ];
        $tabOrder = array_keys($tabs);
        $tabCount = count($tabOrder);
        $nextTabs = [];
        $prevTabs = [];
        foreach ($tabOrder as $i => $k) {
            $nextTabs[$k] = $tabOrder[($i + 1) % $tabCount];
            $prevTabs[$k] = $tabOrder[($i + $tabCount - 1) % $tabCount];
        }
    @endphp
    <nav class="flex w-14 shrink-0 flex-col items-center gap-1 border-r border-gray-800 bg-gray-950/60 py-2"
        role="tablist" aria-label="Panel sections" aria-orientation="vertical">
        @foreach ($tabs as $key => $meta)
            <button type="button" role="tab" id="panel-tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-label="{{ $meta[0] }}"
                :aria-selected="(tab === '{{ $key }}').toString()" :tabindex="tab === '{{ $key }}' ? 0 : -1"
                @click="openTab('{{ $key }}')"
                @keydown.arrow-down.prevent="openTab('{{ $nextTabs[$key] }}'); $nextTick(() => document.getElementById('panel-tab-' + tab)?.focus())"
                @keydown.arrow-up.prevent="openTab('{{ $prevTabs[$key] }}'); $nextTick(() => document.getElementById('panel-tab-' + tab)?.focus())"
                @keydown.arrow-right.prevent="openTab('{{ $nextTabs[$key] }}'); $nextTick(() => document.getElementById('panel-tab-' + tab)?.focus())"
                @keydown.arrow-left.prevent="openTab('{{ $prevTabs[$key] }}'); $nextTick(() => document.getElementById('panel-tab-' + tab)?.focus())"
                class="group relative flex h-10 w-10 shrink-0 items-center justify-center rounded-lg transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500"
                :class="tab === '{{ $key }}' ? 'bg-indigo-600 text-white' : 'text-gray-400 hover:bg-gray-800 hover:text-white'">
                @include('learn.rooms.partials.icon', ['name' => $meta[1], 'class' => 'h-5 w-5'])

                {{-- Badges --}}
                @if ($key === 'chat')
                    <span x-show="unread.chat > 0" x-cloak class="absolute -right-1 -top-1 min-w-[1.1rem] rounded-full bg-red-600 px-1 text-center text-[10px] font-semibold leading-[1.1rem] text-white" x-text="unread.chat > 99 ? '99+' : unread.chat" aria-hidden="true"></span>
                @elseif ($key === 'qa')
                    <span x-show="unread.qa > 0" x-cloak class="absolute -right-1 -top-1 min-w-[1.1rem] rounded-full bg-red-600 px-1 text-center text-[10px] font-semibold leading-[1.1rem] text-white" x-text="unread.qa > 99 ? '99+' : unread.qa" aria-hidden="true"></span>
                @elseif ($key === 'polls')
                    <span x-show="unread.polls > 0" x-cloak class="absolute -right-1 -top-1 min-w-[1.1rem] rounded-full bg-red-600 px-1 text-center text-[10px] font-semibold leading-[1.1rem] text-white" x-text="unread.polls" aria-hidden="true"></span>
                    <span x-show="!unread.polls && openPoll" x-cloak class="absolute right-1 top-1 h-2 w-2 rounded-full bg-gray-500" aria-hidden="true"></span>
                @elseif ($key === 'rooms')
                    <span x-show="breakouts.open" x-cloak class="absolute right-1 top-1 h-2 w-2 rounded-full bg-gray-500" aria-hidden="true"></span>
                @elseif ($key === 'people')
                    <span x-show="waitingGuests.length > 0" x-cloak class="absolute -right-1 -top-1 rounded-full bg-gray-500 px-1 text-[10px] font-semibold leading-4 text-gray-950" x-text="'🚪' + waitingGuests.length" aria-hidden="true"></span>
                    <span x-show="!waitingGuests.length && counts.hands > 0" x-cloak class="absolute -right-1 -top-1 rounded-full bg-gray-500 px-1 text-[10px] font-semibold leading-4 text-gray-950" x-text="'✋' + counts.hands" aria-hidden="true"></span>
                @endif

                {{-- Name on hover (mouse) or keyboard focus --}}
                <span class="pointer-events-none absolute left-full top-1/2 z-50 ml-2 -translate-y-1/2 whitespace-nowrap rounded-md bg-gray-950 px-2 py-1 text-xs font-medium text-white opacity-0 shadow-lg ring-1 ring-gray-700 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100"
                    aria-hidden="true">{{ $meta[0] }}</span>
            </button>
        @endforeach
    </nav>

    <div class="flex min-w-0 flex-1 flex-col">
    <div class="flex h-12 shrink-0 items-center justify-between gap-2 border-b border-gray-800 pl-3 pr-2">
        <h2 class="truncate text-sm font-semibold text-white">
            @foreach ($tabs as $key => $meta)
                <span x-show="tab === '{{ $key }}'" @if ($key !== 'chat') x-cloak @endif>{{ $meta[0] }}</span>
            @endforeach
            <span x-show="tab === 'people'" x-cloak class="ml-1 text-xs font-normal tabular-nums text-gray-500" x-text="counts.participants"></span>
            <span x-show="tab === 'cameras' && cameraTiles.length" x-cloak class="ml-1 text-xs font-normal tabular-nums text-gray-500" x-text="cameraTiles.length"></span>
        </h2>
        <button type="button" @click="closePanel()" x-show="!isLg || autoHide"
            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-300 hover:bg-gray-800 hover:text-white"
            aria-label="Close panel">
            @include('learn.rooms.partials.icon', ['name' => 'x'])
        </button>
    </div>

    {{-- Chat --}}
    <section id="panel-chat" role="tabpanel" aria-labelledby="panel-tab-chat" x-show="tab === 'chat'" class="flex min-h-0 flex-1 flex-col">
        <template x-if="announcements.length">
            <div class="max-h-40 shrink-0 overflow-y-auto border-b border-gray-800 bg-gray-500/10 px-3 py-2" aria-label="Pinned announcements">
                <p class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-gray-500">
                    @include('learn.rooms.partials.icon', ['name' => 'megaphone', 'class' => 'h-4 w-4'])
                    Announcements
                </p>
                <ul class="mt-1 space-y-1.5" role="list">
                    <template x-for="a in announcements" :key="'a' + a.id">
                        <li class="text-sm text-gray-500">
                            <p class="whitespace-pre-wrap [overflow-wrap:anywhere]">@include('learn.rooms.partials.classroom-linked-text', ['text' => 'a.body', 'linkClass' => 'font-medium text-gray-500 underline underline-offset-2 hover:text-white'])</p>
                            <p class="text-[11px] text-gray-500/80"><span x-text="a.user.name"></span> · <span x-text="formatTime(a.created_at)"></span></p>
                        </li>
                    </template>
                </ul>
            </div>
        </template>

        <div x-ref="chatList" class="min-h-0 flex-1 overflow-y-auto overflow-x-hidden px-3 py-3" aria-live="polite" aria-relevant="additions">
            <template x-if="feedLoaded && chatMessages.length === 0">
                <div class="py-10 text-center text-sm text-gray-400">
                    <p class="font-medium text-gray-300">No messages yet.</p>
                    <p class="mt-1" x-text="canChat ? 'Say hello to the class!' : chatDisabledText"></p>
                </div>
            </template>
            <template x-if="!feedLoaded">
                <p class="py-10 text-center text-sm text-gray-400">Loading messages…</p>
            </template>
            {{-- Chat bubbles: mine on the right, everyone else on the left (consecutive messages grouped). --}}
            <template x-for="(m, i) in chatMessages" :key="m.id">
                <div class="group flex items-end gap-2" :id="'room-msg-' + m.id"
                    :class="[isMine(m) ? 'flex-row-reverse' : '', startsGroup(i) ? 'mt-3' : 'mt-0.5']">
                    {{-- Avatar (others only, on the first message of a group) --}}
                    <div class="h-7 w-7 shrink-0" x-show="!isMine(m)" aria-hidden="true">
                        <div x-show="endsGroup(i)" class="flex h-7 w-7 items-center justify-center rounded-full bg-gray-700 text-xs font-semibold text-gray-200"
                            x-text="(m.user.name || '?').trim().charAt(0).toUpperCase()"></div>
                    </div>

                    <div class="flex min-w-0 max-w-[80%] flex-col" :class="isMine(m) ? 'items-end' : 'items-start'">
                        <p x-show="startsGroup(i) && !isMine(m)" class="mb-0.5 flex items-center gap-1.5 px-1 text-xs">
                            <span class="font-semibold text-gray-200" x-text="m.user.name"></span>
                            <span x-show="m.is_host" class="rounded bg-indigo-600 px-1 text-[10px] font-semibold uppercase text-white">Host</span>
                        </p>
                        <div class="max-w-full rounded-2xl px-3 py-1.5 text-sm"
                            :class="[
                                isMine(m) ? 'bg-indigo-600 text-white' : 'bg-gray-800 text-gray-100',
                                isMine(m) && endsGroup(i) ? 'rounded-br-sm' : '',
                                !isMine(m) && endsGroup(i) ? 'rounded-bl-sm' : '',
                                m.is_deleted ? 'opacity-70' : '',
                            ]">
                            <template x-if="!m.is_deleted && m.reply_to">
                                <button type="button" @click="showQuoted(m)" class="mb-1 block w-full rounded-md border-l-2 border-current bg-black/20 px-2 py-1 text-left text-xs">
                                    <span class="block font-semibold" x-show="!quoteOf(m).is_deleted" x-text="quoteOf(m).name"></span>
                                    <span class="block truncate opacity-80" x-text="quoteOf(m).is_deleted ? 'Message removed' : quoteOf(m).body"></span>
                                </button>
                            </template>
                            <p x-show="!m.is_deleted" class="whitespace-pre-wrap [overflow-wrap:anywhere]">@include('learn.rooms.partials.classroom-linked-text', ['text' => 'm.body'])</p>
                            <p x-show="m.is_deleted" class="italic" :class="isMine(m) ? 'text-indigo-100' : 'text-gray-400'">Message removed</p>
                            <p class="mt-0.5 text-right text-[10px] leading-none" :class="isMine(m) ? 'text-indigo-200' : 'text-gray-500'" x-text="formatTime(m.created_at)"></p>
                        </div>
                    </div>

                    <div class="mb-1 flex shrink-0 items-center" :class="isMine(m) ? 'flex-row-reverse' : ''">
                        <button type="button" x-show="canChat && !m.is_deleted" @click="startReply(m)"
                            class="rounded p-1 text-gray-500 opacity-100 hover:bg-gray-800 hover:text-gray-200 focus-visible:opacity-100 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:focus-visible:opacity-100 [@media(hover:hover)]:group-hover:opacity-100"
                            aria-label="Reply" title="Reply">
                            @include('learn.rooms.partials.icon', ['name' => 'reply', 'class' => 'h-4 w-4'])
                        </button>
                        <button type="button" x-show="!m.is_deleted && m.body" @click="copyMessage(m)"
                            class="rounded p-1 opacity-100 hover:bg-gray-800 focus-visible:opacity-100 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:focus-visible:opacity-100 [@media(hover:hover)]:group-hover:opacity-100"
                            :class="copiedId === m.id ? 'text-gray-500 !opacity-100' : 'text-gray-500 hover:text-gray-200'"
                            :aria-label="copiedId === m.id ? 'Message copied' : 'Copy message'" :title="copiedId === m.id ? 'Copied' : 'Copy'">
                            <span x-show="copiedId !== m.id">@include('learn.rooms.partials.icon', ['name' => 'copy', 'class' => 'h-4 w-4'])</span>
                            <span x-show="copiedId === m.id" x-cloak>@include('learn.rooms.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])</span>
                        </button>
                        <button type="button" x-show="m.can_delete" @click="askDelete(m)" :disabled="busy.message === m.id"
                            class="rounded p-1 text-gray-500 opacity-100 hover:bg-gray-800 hover:text-red-400 focus-visible:opacity-100 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:focus-visible:opacity-100 [@media(hover:hover)]:group-hover:opacity-100"
                            aria-label="Delete message" title="Delete">
                            @include('learn.rooms.partials.icon', ['name' => 'trash', 'class' => 'h-4 w-4'])
                        </button>
                    </div>
                </div>
            </template>
        </div>

        <form class="shrink-0 border-t border-gray-800 p-3" @submit.prevent="send('chat')">
            <template x-if="canChat">
                <div>
                    <div x-show="replyingTo && !announceMode" x-cloak class="mb-2 flex items-start gap-2 rounded-md border-l-2 border-indigo-500 bg-gray-800/70 px-3 py-1.5 text-xs">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-gray-100">Replying to <span x-text="replyingTo?.user?.name"></span></p>
                            <p class="truncate text-gray-400" x-text="replyingTo?.body"></p>
                        </div>
                        <button type="button" @click="replyingTo = null" class="rounded p-1 text-gray-400 hover:text-white" aria-label="Cancel reply" title="Cancel reply">
                            @include('learn.rooms.partials.icon', ['name' => 'x', 'class' => 'h-4 w-4'])
                        </button>
                    </div>
                    <label for="chat-input" class="sr-only" x-text="announceMode ? 'Announcement' : 'Message'">Message</label>
                    <div class="flex items-end gap-2">
                        <textarea id="chat-input" x-model="drafts.chat" rows="2" :maxlength="cfg.maxMessageLength"
                            @keydown="onComposerKey($event, 'chat')"
                            :placeholder="announceMode ? 'Write an announcement for everyone…' : 'Write a message…'"
                            class="block min-h-[2.5rem] w-full resize-none rounded-lg border-0 bg-gray-800 px-3 py-2 text-sm text-white placeholder-gray-500 ring-1 ring-inset ring-gray-700 focus:ring-2 focus:ring-indigo-500"
                            :class="announceMode && 'ring-gray-300'"></textarea>
                        <button type="submit" :disabled="sending.chat || !drafts.chat.trim()"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white hover:bg-indigo-500 disabled:opacity-50"
                            :aria-label="announceMode ? 'Post announcement' : 'Send message'">
                            @include('learn.rooms.partials.icon', ['name' => 'send', 'class' => 'h-5 w-5'])
                        </button>
                    </div>
                    <template x-if="isManager && urls.studio">
                        <label class="mt-2 inline-flex items-center gap-2 text-xs text-gray-300">
                            <input type="checkbox" x-model="announceMode" class="rounded border-gray-600 bg-gray-800 text-gray-700 focus:ring-gray-300">
                            Post as an announcement (pinned and notified)
                        </label>
                    </template>
                    <p x-show="composerError.chat" class="mt-1 text-xs text-red-400" role="alert" x-text="composerError.chat"></p>
                </div>
            </template>
            <template x-if="!canChat">
                <p class="text-center text-xs text-gray-400" x-text="chatDisabledText"></p>
            </template>
        </form>
    </section>

    {{-- Cameras: everyone's video (the stage keeps the speaker full size). Click a face to put it on the stage. --}}
    <section id="panel-cameras" role="tabpanel" aria-labelledby="panel-tab-cameras" x-show="tab === 'cameras'" x-cloak class="min-h-0 flex-1 overflow-y-auto p-2">
        <template x-if="!inCall">
            <p class="px-2 py-10 text-center text-sm text-gray-400">Join the class to see everyone’s camera here.</p>
        </template>
        <template x-if="inCall && cameraTiles.length <= 1">
            <p class="px-2 pb-3 pt-1 text-center text-xs text-gray-400">Only you are in the video call so far.</p>
        </template>
        <div x-show="inCall" class="grid grid-cols-2 gap-2" role="list" aria-label="Participants' cameras">
            <template x-for="t in cameraTiles" :key="'cam-' + t.id">
                <div class="aspect-video cursor-pointer" role="listitem" @click="pin(t)" :title="'Show ' + t.name + ' on the main screen'">
                    @include('learn.rooms.partials.classroom-tile', ['big' => false])
                </div>
            </template>
        </div>
        <p x-show="inCall && pinnedId" x-cloak class="mt-3 text-center text-xs text-gray-400">
            <button type="button" @click="pinnedId = null; $nextTick(() => attachVideos())" class="font-medium text-indigo-300 hover:text-indigo-200">Back to the active speaker</button>
        </p>
    </section>

    {{-- Q&A --}}
    <section id="panel-qa" role="tabpanel" aria-labelledby="panel-tab-qa" x-show="tab === 'qa'" x-cloak class="flex min-h-0 flex-1 flex-col">
        <div class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-800 px-3 py-2">
            <div class="inline-flex rounded-lg bg-gray-800 p-0.5 text-xs" role="group" aria-label="Filter questions">
                @foreach (['all' => 'All', 'open' => 'Open', 'answered' => 'Answered'] as $key => $label)
                    <button type="button" @click="qaFilter = '{{ $key }}'" :aria-pressed="(qaFilter === '{{ $key }}').toString()"
                        class="rounded-md px-2.5 py-1 font-medium"
                        :class="qaFilter === '{{ $key }}' ? 'bg-gray-700 text-white' : 'text-gray-400 hover:text-gray-200'">{{ $label }}</button>
                @endforeach
            </div>
            <span class="text-xs text-gray-400"><span class="tabular-nums" x-text="counts.questions_open"></span> open</span>
        </div>

        <div x-ref="qaList" class="min-h-0 flex-1 space-y-2 overflow-y-auto overflow-x-hidden px-3 py-3" aria-live="polite" aria-relevant="additions">
            <template x-if="feedLoaded && questions.length === 0">
                <div class="py-10 text-center text-sm text-gray-400">
                    <p class="font-medium text-gray-300" x-text="qaFilter === 'all' ? 'No questions yet.' : (qaFilter === 'open' ? 'No open questions.' : 'No answered questions yet.')"></p>
                    <p class="mt-1" x-show="qaFilter === 'all'" x-text="canAsk ? 'Ask the host anything about the class.' : askDisabledText"></p>
                </div>
            </template>
            <template x-for="q in questions" :key="q.id">
                <div class="rounded-lg bg-gray-800/60 p-3 ring-1 ring-gray-800" :class="q.is_answered && 'opacity-80'">
                    <p class="flex flex-wrap items-baseline gap-x-1.5 text-xs">
                        <span class="font-semibold text-gray-100" x-text="q.user.name"></span>
                        <span class="text-gray-500" x-text="formatTime(q.created_at)"></span>
                        <span x-show="q.is_answered" class="rounded bg-gray-900/20 px-1.5 text-[10px] font-semibold uppercase text-gray-500">Answered</span>
                    </p>
                    <p x-show="!q.is_deleted" class="mt-1 whitespace-pre-wrap [overflow-wrap:anywhere] text-sm text-gray-100">@include('learn.rooms.partials.classroom-linked-text', ['text' => 'q.body', 'linkClass' => 'text-indigo-300 underline underline-offset-2 hover:text-indigo-200'])</p>
                    <p x-show="q.is_deleted" class="mt-1 text-sm italic text-gray-500">Question removed</p>
                    <div class="mt-2 flex flex-wrap gap-2" x-show="!q.is_deleted || q.can_answer || q.can_delete">
                        <button type="button" x-show="q.can_answer" @click="answer(q)" :disabled="busy.message === q.id"
                            class="inline-flex items-center gap-1 rounded-md bg-gray-900 px-2 py-1 text-xs font-semibold text-white hover:bg-gray-500 disabled:opacity-60">
                            @include('learn.rooms.partials.icon', ['name' => 'check-circle', 'class' => 'h-4 w-4'])
                            Mark answered
                        </button>
                        <button type="button" x-show="!q.is_deleted && q.body" @click="copyMessage(q)"
                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ring-gray-700"
                            :class="copiedId === q.id ? 'text-gray-500' : 'text-gray-300 hover:text-white'"
                            :aria-label="copiedId === q.id ? 'Question copied' : 'Copy question'">
                            <span x-show="copiedId !== q.id">@include('learn.rooms.partials.icon', ['name' => 'copy', 'class' => 'h-4 w-4'])</span>
                            <span x-show="copiedId === q.id" x-cloak>@include('learn.rooms.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4'])</span>
                            <span x-text="copiedId === q.id ? 'Copied' : 'Copy'">Copy</span>
                        </button>
                        <button type="button" x-show="q.can_delete" @click="askDelete(q)" :disabled="busy.message === q.id"
                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium text-gray-300 ring-1 ring-inset ring-gray-700 hover:text-red-400"
                            aria-label="Delete question">
                            @include('learn.rooms.partials.icon', ['name' => 'trash', 'class' => 'h-4 w-4'])
                            Delete
                        </button>
                    </div>
                </div>
            </template>
        </div>

        <form class="shrink-0 border-t border-gray-800 p-3" @submit.prevent="send('question')">
            <template x-if="canAsk">
                <div>
                    <label for="question-input" class="sr-only">Your question</label>
                    <div class="flex items-end gap-2">
                        <textarea id="question-input" x-model="drafts.question" rows="2" :maxlength="cfg.maxMessageLength"
                            @keydown="onComposerKey($event, 'question')" placeholder="Ask the host a question…"
                            class="block min-h-[2.5rem] w-full resize-none rounded-lg border-0 bg-gray-800 px-3 py-2 text-sm text-white placeholder-gray-500 ring-1 ring-inset ring-gray-700 focus:ring-2 focus:ring-indigo-500"></textarea>
                        <button type="submit" :disabled="sending.question || !drafts.question.trim()"
                            class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white hover:bg-indigo-500 disabled:opacity-50"
                            aria-label="Send question">
                            @include('learn.rooms.partials.icon', ['name' => 'send', 'class' => 'h-5 w-5'])
                        </button>
                    </div>
                    <p x-show="composerError.question" class="mt-1 text-xs text-red-400" role="alert" x-text="composerError.question"></p>
                </div>
            </template>
            <template x-if="!canAsk">
                <p class="text-center text-xs text-gray-400" x-text="askDisabledText"></p>
            </template>
        </form>
    </section>

    {{-- Polls & quizzes --}}
    <section id="panel-polls" role="tabpanel" aria-labelledby="panel-tab-polls" x-show="tab === 'polls'" x-cloak class="min-h-0 flex-1 overflow-y-auto p-3">
        {{-- Host: ask a new poll --}}
        <template x-if="isManager && room.status === 'live'">
            <form @submit.prevent="createPoll()" class="mb-4 space-y-2 rounded-lg bg-gray-800/70 p-3">
                <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">New poll</p>
                <label class="sr-only" for="poll-question">Question</label>
                <textarea id="poll-question" x-model="pollDraft.question" rows="2" maxlength="300" required
                    class="w-full resize-none rounded-md border-0 bg-gray-900 px-2.5 py-2 text-sm text-gray-100 placeholder-gray-500 ring-1 ring-gray-700 focus:ring-2 focus:ring-indigo-500"
                    placeholder="Ask the class a question…"></textarea>
                <template x-for="(opt, i) in pollDraft.options" :key="i">
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click="pollDraft.correct = pollDraft.correct === i ? null : i"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md ring-1 transition"
                            :class="pollDraft.correct === i ? 'bg-gray-900 text-white ring-gray-300' : 'text-gray-500 ring-gray-700 hover:text-gray-200'"
                            :aria-pressed="(pollDraft.correct === i).toString()"
                            :aria-label="'Mark option ' + (i + 1) + ' as the right answer'"
                            :title="pollDraft.correct === i ? 'Right answer (quiz)' : 'Mark as the right answer to make this a quiz'">
                            @include('learn.rooms.partials.icon', ['name' => 'check-circle', 'class' => 'h-4 w-4'])
                        </button>
                        <input type="text" x-model="pollDraft.options[i]" maxlength="120" :aria-label="'Option ' + (i + 1)"
                            class="min-w-0 flex-1 rounded-md border-0 bg-gray-900 px-2.5 py-1.5 text-sm text-gray-100 placeholder-gray-500 ring-1 ring-gray-700 focus:ring-2 focus:ring-indigo-500"
                            :placeholder="'Option ' + (i + 1)">
                        <button type="button" x-show="pollDraft.options.length > 2" @click="removePollOption(i)"
                            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-gray-500 hover:bg-gray-700 hover:text-gray-200"
                            :aria-label="'Remove option ' + (i + 1)">
                            @include('learn.rooms.partials.icon', ['name' => 'x', 'class' => 'h-4 w-4'])
                        </button>
                    </div>
                </template>
                <div class="flex items-center justify-between gap-2">
                    <button type="button" @click="addPollOption()" :class="pollDraft.options.length >= pollMaxOptions ? 'invisible' : ''"
                        class="text-xs font-medium text-indigo-300 hover:text-indigo-200">+ Add option</button>
                    <button type="submit" :disabled="pollBusy === 'create'"
                        class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                        x-text="pollDraft.correct !== null ? 'Start quiz' : 'Start poll'"></button>
                </div>
                <p x-show="pollDraft.error" x-cloak class="text-xs text-red-400" x-text="pollDraft.error" role="alert"></p>
                <p class="text-[11px] text-gray-500">Tick an option to make it a quiz. Starting a new poll closes the open one. Participants vote; you see the live count here (hosts do not vote).</p>
            </form>
        </template>

        <template x-if="polls.length === 0">
            <p class="px-2 py-10 text-center text-sm text-gray-400" x-text="isManager ? 'No polls yet in this class.' : 'No polls yet. When the host asks one, it appears here.'"></p>
        </template>

        <ul class="space-y-3" role="list">
            <template x-for="poll in [...polls].reverse()" :key="poll.id">
                <li class="rounded-lg bg-gray-800/70 p-3">
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-sm font-medium text-gray-100" x-text="poll.question"></p>
                        <span class="shrink-0 rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase"
                            :class="poll.is_open ? 'bg-gray-500/20 text-gray-500' : 'bg-gray-700 text-gray-400'"
                            x-text="(poll.is_quiz ? 'Quiz' : 'Poll') + (poll.is_open ? ' · open' : ' · closed')"></span>
                    </div>

                    <div class="mt-2 space-y-1.5">
                        <template x-for="(opt, i) in poll.options" :key="i">
                            <button type="button" @click="vote(poll, i)"
                                :disabled="isManager || !poll.is_open || poll.my_vote !== null || pollBusy !== null"
                                class="relative block w-full overflow-hidden rounded-md px-2.5 py-2 text-left text-sm ring-1 transition enabled:hover:ring-indigo-400"
                                :class="poll.my_vote === i ? 'ring-indigo-500' : (poll.correct_option === i ? 'ring-gray-300' : 'ring-gray-700')"
                                :aria-pressed="(poll.my_vote === i).toString()">
                                {{-- Result bar (managers, or everyone once closed) --}}
                                <span x-show="poll.results" class="absolute inset-y-0 left-0 transition-all"
                                    :class="poll.correct_option === i ? 'bg-gray-900/30' : 'bg-indigo-600/25'"
                                    :style="'width:' + pollPercent(poll, i) + '%'"></span>
                                <span class="relative flex items-center justify-between gap-2">
                                    <span class="flex min-w-0 items-center gap-1.5 text-gray-100">
                                        <span x-show="poll.correct_option === i" class="shrink-0 text-gray-500" aria-label="Right answer">✓</span>
                                        <span class="truncate" x-text="opt"></span>
                                        <span x-show="poll.my_vote === i" class="shrink-0 text-[11px] text-indigo-300">(your answer)</span>
                                    </span>
                                    <span x-show="poll.results" class="shrink-0 text-xs tabular-nums text-gray-300"
                                        x-text="pollPercent(poll, i) + '% · ' + (poll.results ? poll.results[i] : 0)"></span>
                                </span>
                            </button>
                        </template>
                    </div>

                    <div class="mt-2 flex items-center justify-between gap-2 text-xs text-gray-400">
                        <span>
                            <span class="tabular-nums" x-text="poll.total"></span> <span x-text="poll.total === 1 ? 'vote' : 'votes'"></span>
                            <template x-if="!isManager && poll.is_open">
                                <span x-text="poll.my_vote !== null ? ' · Thanks! Results show when the host closes the poll.' : ' · Tap your answer'"></span>
                            </template>
                            <template x-if="!isManager && !poll.is_open && poll.is_quiz && poll.my_vote !== null">
                                <span :class="poll.my_vote === poll.correct_option ? 'text-gray-500' : 'text-gray-500'"
                                    x-text="poll.my_vote === poll.correct_option ? ' · You got it right 🎉' : ' · Not quite this time'"></span>
                            </template>
                        </span>
                        <button type="button" x-show="isManager && poll.is_open" @click="closePoll(poll)" :disabled="pollBusy !== null"
                            class="rounded-md bg-gray-700 px-2 py-1 font-medium text-gray-100 hover:bg-gray-600 disabled:opacity-50">Close &amp; show results</button>
                    </div>
                </li>
            </template>
        </ul>
    </section>

    {{-- Breakout rooms (host only) --}}
    @if ($isManager)
    <section id="panel-rooms" role="tabpanel" aria-labelledby="panel-tab-rooms" x-show="tab === 'rooms'" x-cloak class="min-h-0 flex-1 overflow-y-auto p-3 text-sm">
        <template x-if="room.status !== 'live'">
            <p class="px-2 py-10 text-center text-gray-400">Breakout rooms can be used once the class is live.</p>
        </template>
        <template x-if="room.status === 'live'">
            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-2 rounded-lg bg-gray-800/70 p-3">
                    <label class="flex items-center gap-2 text-xs text-gray-300">
                        Rooms
                        <input type="number" min="1" max="20" :value="breakouts.count || 2" @change="setBreakoutCount($event.target.value)"
                            :disabled="breakoutBusy !== null"
                            class="w-16 rounded-md border-0 bg-gray-900 px-2 py-1 text-sm text-gray-100 ring-1 ring-gray-700 focus:ring-2 focus:ring-indigo-500">
                    </label>
                    <button type="button" @click="shuffleBreakouts()" :disabled="breakoutBusy !== null"
                        class="rounded-md bg-gray-700 px-2.5 py-1 text-xs font-medium text-gray-100 hover:bg-gray-600 disabled:opacity-50">Shuffle everyone</button>
                    <span class="flex-1"></span>
                    <button type="button" x-show="!breakouts.open" @click="openBreakouts()" :disabled="breakoutBusy !== null || !breakouts.count"
                        class="rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50">Open rooms</button>
                    <button type="button" x-show="breakouts.open" x-cloak @click="closeBreakouts()" :disabled="breakoutBusy !== null"
                        class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-500 disabled:opacity-50">Close rooms</button>
                </div>
                <p class="px-1 text-[11px] text-gray-500" x-text="breakouts.open
                    ? 'Rooms are open. Everyone is in their room; changing a room moves that person at once. Announcements and questions still reach the whole class.'
                    : 'Set how many rooms, then shuffle or pick a room for each person. Nobody moves until you open the rooms.'"></p>

                {{-- Main room + each breakout room with its people --}}
                <template x-for="n in [0, ...Array.from({ length: breakouts.count }, (_, i) => i + 1)]" :key="n">
                    <div class="rounded-lg ring-1" :class="currentBreakout === (n || null) ? 'ring-indigo-500' : 'ring-gray-800'">
                        <div class="flex items-center justify-between gap-2 border-b border-gray-800 px-3 py-2">
                            <p class="font-medium text-gray-100">
                                <span x-text="n ? 'Room ' + n : 'Main room'"></span>
                                <span class="ml-1 text-xs font-normal text-gray-500" x-text="roomMembers(n).length + (roomMembers(n).length === 1 ? ' person' : ' people')"></span>
                            </p>
                            <button type="button" x-show="inCall && (n === 0 || breakouts.open) && currentBreakout !== (n || null)" @click="visitRoom(n || null)" :disabled="moving"
                                class="rounded-md bg-gray-700 px-2 py-1 text-xs font-medium text-gray-100 hover:bg-gray-600 disabled:opacity-50"
                                x-text="n ? 'Join' : 'Back here'"></button>
                            <span x-show="currentBreakout === (n || null)" class="text-xs text-indigo-300">You are here</span>
                        </div>
                        <ul class="divide-y divide-gray-800" role="list">
                            <template x-for="p in roomMembers(n)" :key="p.user_id">
                                <li class="flex items-center justify-between gap-2 px-3 py-1.5">
                                    <span class="min-w-0 truncate text-gray-200">
                                        <span x-show="p.hand_raised_at" aria-label="Hand raised">✋ </span><span x-text="p.name"></span>
                                    </span>
                                    <select @change="assignBreakout(p, $event.target.value)" :disabled="breakoutBusy !== null"
                                        class="rounded-md border-0 bg-gray-900 py-0.5 pl-2 pr-7 text-xs text-gray-100 ring-1 ring-gray-700"
                                        :aria-label="'Room for ' + p.name">
                                        <option value="0" :selected="!p.breakout">Main</option>
                                        <template x-for="r in breakouts.count" :key="r">
                                            <option :value="r" :selected="p.breakout === r" x-text="'Room ' + r"></option>
                                        </template>
                                    </select>
                                </li>
                            </template>
                            <template x-if="roomMembers(n).length === 0">
                                <li class="px-3 py-2 text-xs text-gray-500">Nobody yet.</li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>
        </template>
    </section>
    @endif

    {{-- People --}}
    <section id="panel-people" role="tabpanel" aria-labelledby="panel-tab-people" x-show="tab === 'people'" x-cloak class="flex min-h-0 flex-1 flex-col">
        <div class="flex shrink-0 items-center justify-between gap-2 border-b border-gray-800 px-3 py-2 text-xs text-gray-400">
            <span><span class="tabular-nums" x-text="counts.participants"></span> in the class<span x-show="counts.hands > 0" x-cloak> · ✋ <span class="tabular-nums" x-text="counts.hands"></span></span></span>
            <template x-if="isManager && room.status === 'live'">
                <div class="flex items-center gap-1">
                    <button type="button" x-show="counts.hands > 0" @click="lowerAllHands()" :disabled="busy.mod"
                        class="rounded-md px-2 py-1 font-medium text-gray-500 hover:bg-gray-800 hover:text-gray-500 disabled:opacity-50">Lower hands</button>
                </div>
            </template>
        </div>
        {{-- Waiting room (host): guests at the door --}}
        <template x-if="isManager && waitingGuests.length">
            <div class="shrink-0 border-b border-gray-800 bg-gray-500/10 px-3 py-2">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-semibold text-gray-500">🚪 Waiting to join (<span x-text="waitingGuests.length"></span>)</p>
                    <button type="button" x-show="waitingGuests.length > 1" @click="admitAllGuests()" :disabled="guestBusy !== null"
                        class="rounded-md px-2 py-0.5 text-xs font-medium text-gray-500 hover:bg-gray-800 disabled:opacity-50">Admit all</button>
                </div>
                <ul class="mt-1 space-y-1" role="list">
                    <template x-for="g in waitingGuests" :key="g.user_id">
                        <li class="flex items-center justify-between gap-2">
                            <span class="min-w-0 truncate text-sm text-gray-100"><span x-text="g.name"></span> <span class="text-xs text-gray-500">(guest)</span></span>
                            <span class="flex shrink-0 gap-1">
                                <button type="button" @click="admitGuest(g)" :disabled="guestBusy !== null"
                                    class="rounded-md bg-gray-900 px-2 py-0.5 text-xs font-semibold text-white hover:bg-gray-500 disabled:opacity-50">Admit</button>
                                <button type="button" @click="denyGuest(g)" :disabled="guestBusy !== null"
                                    class="rounded-md bg-gray-700 px-2 py-0.5 text-xs text-gray-200 hover:bg-gray-600 disabled:opacity-50">Deny</button>
                            </span>
                        </li>
                    </template>
                </ul>
            </div>
        </template>
        <ul class="min-h-0 flex-1 divide-y divide-gray-800 overflow-y-auto" role="list">
            <template x-if="feedLoaded && participants.length === 0">
                <li class="px-3 py-10 text-center text-sm text-gray-400">No one is in the class yet.</li>
            </template>
            <template x-for="p in sortedParticipants" :key="p.user_id">
                <li class="px-3 py-2.5" x-data="{ open: false }">
                    <div class="flex items-center gap-3">
                        <div class="relative flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-700 text-sm font-semibold text-gray-200" aria-hidden="true">
                            <span x-text="(p.name || '?').trim().charAt(0).toUpperCase()"></span>
                            <span x-show="tileState(p.identity) && tileState(p.identity).speaking" class="absolute inset-0 rounded-full ring-2 ring-gray-300"></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-gray-100">
                                <span x-text="p.name"></span>
                                <span x-show="p.is_me" class="font-normal text-gray-400">(you)</span>
                                <span x-show="p.is_guest" class="ml-1 rounded bg-gray-700 px-1 text-[10px] font-medium text-gray-300">Guest</span>
                            </p>
                            <p class="text-xs" :class="p.hand_raised_at ? 'text-gray-500' : (p.role === 'host' ? 'text-indigo-300' : 'text-gray-500')"
                                x-text="p.hand_raised_at ? '✋ Hand raised' + (counts.hands > 1 ? ' · #' + handPosition(p.identity) : '')
                                    : (p.role === 'host' ? 'Host' : (tileState(p.identity) ? 'In the video call' : 'Watching the class page'))"></p>
                        </div>
                        <button type="button" x-show="isManager && p.hand_raised_at && !p.is_me" @click="lowerHand(p)" :disabled="busy.mod"
                            class="shrink-0 rounded-md bg-gray-500/15 px-2 py-1 text-xs font-medium text-gray-500 hover:bg-gray-500/25 disabled:opacity-50"
                            :aria-label="'Lower ' + p.name + '’s hand'">Lower</button>
                        {{-- Live state from the SFU. Hosts tap a mic / camera that is on to turn it off, or one that is off to ask the person to turn it on. --}}
                        <div class="flex shrink-0 items-center gap-0.5 text-gray-400">
                            <span x-show="tileState(p.identity) && tileState(p.identity).screen" class="p-1 text-indigo-300" title="Sharing the screen">
                                @include('learn.rooms.partials.icon', ['name' => 'screen', 'class' => 'h-4 w-4'])<span class="sr-only">Sharing the screen</span>
                            </span>

                            {{-- Camera --}}
                            <button type="button" x-show="canMute(p)"
                                @click="tileState(p.identity) && tileState(p.identity).cam ? muteParticipant(p, 'video') : askToTurnOn(p, 'video')"
                                :disabled="busy.mod || !tileState(p.identity) || !inCall"
                                class="rounded p-1 disabled:cursor-default"
                                :class="tileState(p.identity) && tileState(p.identity).cam ? 'text-gray-100 enabled:hover:bg-red-500/20 enabled:hover:text-red-300' : 'text-gray-600 enabled:hover:bg-gray-500/20 enabled:hover:text-gray-500'"
                                :title="tileState(p.identity) && tileState(p.identity).cam ? 'Turn off ' + p.name + '’s camera' : (tileState(p.identity) && inCall ? 'Ask ' + p.name + ' to turn on their camera' : 'Camera off')"
                                :aria-label="tileState(p.identity) && tileState(p.identity).cam ? 'Turn off ' + p.name + '’s camera' : (tileState(p.identity) && inCall ? 'Ask ' + p.name + ' to turn on their camera' : p.name + '’s camera is off')">
                                <span x-show="tileState(p.identity) && tileState(p.identity).cam">@include('learn.rooms.partials.icon', ['name' => 'camera', 'class' => 'h-4 w-4'])</span>
                                <span x-show="!(tileState(p.identity) && tileState(p.identity).cam)">@include('learn.rooms.partials.icon', ['name' => 'camera-off', 'class' => 'h-4 w-4'])</span>
                            </button>
                            <span x-show="!canMute(p)" class="p-1" :class="tileState(p.identity) && tileState(p.identity).cam ? 'text-gray-200' : 'text-gray-600'"
                                :title="tileState(p.identity) && tileState(p.identity).cam ? 'Camera on' : 'Camera off'">
                                <span x-show="tileState(p.identity) && tileState(p.identity).cam">@include('learn.rooms.partials.icon', ['name' => 'camera', 'class' => 'h-4 w-4'])</span>
                                <span x-show="!(tileState(p.identity) && tileState(p.identity).cam)">@include('learn.rooms.partials.icon', ['name' => 'camera-off', 'class' => 'h-4 w-4'])</span>
                                <span class="sr-only" x-text="tileState(p.identity) && tileState(p.identity).cam ? 'Camera on' : 'Camera off'"></span>
                            </span>

                            {{-- Microphone --}}
                            <button type="button" x-show="canMute(p)"
                                @click="tileState(p.identity) && tileState(p.identity).mic ? muteParticipant(p, 'audio') : askToTurnOn(p, 'audio')"
                                :disabled="busy.mod || !tileState(p.identity) || !inCall"
                                class="rounded p-1 disabled:cursor-default"
                                :class="tileState(p.identity) && tileState(p.identity).mic ? 'text-gray-100 enabled:hover:bg-red-500/20 enabled:hover:text-red-300' : 'text-red-400 enabled:hover:bg-gray-500/20 enabled:hover:text-gray-500'"
                                :title="tileState(p.identity) && tileState(p.identity).mic ? 'Mute ' + p.name : (tileState(p.identity) && inCall ? 'Ask ' + p.name + ' to unmute' : 'Microphone off')"
                                :aria-label="tileState(p.identity) && tileState(p.identity).mic ? 'Mute ' + p.name : (tileState(p.identity) && inCall ? 'Ask ' + p.name + ' to unmute' : p.name + '’s microphone is off')">
                                <span x-show="tileState(p.identity) && tileState(p.identity).mic">@include('learn.rooms.partials.icon', ['name' => 'mic', 'class' => 'h-4 w-4'])</span>
                                <span x-show="!(tileState(p.identity) && tileState(p.identity).mic)">@include('learn.rooms.partials.icon', ['name' => 'mic-off', 'class' => 'h-4 w-4'])</span>
                            </button>
                            <span x-show="!canMute(p)" class="p-1" :class="tileState(p.identity) && tileState(p.identity).mic ? 'text-gray-200' : 'text-red-400'"
                                :title="tileState(p.identity) && tileState(p.identity).mic ? 'Microphone on' : 'Microphone off'">
                                <span x-show="tileState(p.identity) && tileState(p.identity).mic">@include('learn.rooms.partials.icon', ['name' => 'mic', 'class' => 'h-4 w-4'])</span>
                                <span x-show="!(tileState(p.identity) && tileState(p.identity).mic)">@include('learn.rooms.partials.icon', ['name' => 'mic-off', 'class' => 'h-4 w-4'])</span>
                                <span class="sr-only" x-text="tileState(p.identity) && tileState(p.identity).mic ? 'Microphone on' : 'Microphone off'"></span>
                            </span>
                        </div>
                        <button type="button" x-show="inCall && tileState(p.identity)" @click="pinParticipant(p)"
                            class="shrink-0 rounded p-1 text-gray-400 hover:bg-gray-800 hover:text-white" :aria-label="'Pin ' + p.name" title="Pin to the main view">
                            @include('learn.rooms.partials.icon', ['name' => 'pin', 'class' => 'h-4 w-4'])
                        </button>
                        <button type="button" x-show="canModerate(p)" @click="open = !open" :aria-expanded="open.toString()"
                            class="shrink-0 rounded p-1 text-gray-400 hover:bg-gray-800 hover:text-white" :aria-label="'Host controls for ' + p.name" title="Host controls">
                            @include('learn.rooms.partials.icon', ['name' => 'dots', 'class' => 'h-4 w-4'])
                        </button>
                    </div>

                    {{-- Host controls for this person --}}
                    <template x-if="canModerate(p)">
                        <div x-show="open" x-cloak class="mt-2 space-y-2 rounded-lg bg-gray-800/70 p-2 text-xs">
                            <div class="flex flex-wrap gap-1" x-show="tileState(p.identity) && tileState(p.identity).screen">
                                <button type="button" @click="muteParticipant(p, 'screen')" :disabled="busy.mod"
                                    class="rounded-md bg-gray-700 px-2 py-1 font-medium text-gray-100 hover:bg-gray-600 disabled:opacity-50">Stop screen share</button>
                            </div>
                            <template x-if="p.permissions">
                                <div class="space-y-1">
                                    <p class="text-[11px] uppercase tracking-wide text-gray-500">May use</p>
                                    @foreach (['audio' => 'Microphone', 'video' => 'Camera', 'screen' => 'Screen share'] as $key => $label)
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-gray-300">{{ $label }}</span>
                                            <button type="button" role="switch" :aria-checked="(!!p.permissions.{{ $key }}).toString()" :disabled="busy.mod"
                                                @click="setParticipantRight(p, '{{ $key }}', !p.permissions.{{ $key }})"
                                                :aria-label="'{{ $label }} for ' + p.name"
                                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition disabled:opacity-50"
                                                :class="p.permissions.{{ $key }} ? 'bg-gray-500' : 'bg-gray-600'">
                                                <span class="inline-block h-4 w-4 rounded-full bg-white shadow transition" :class="p.permissions.{{ $key }} ? 'translate-x-4' : 'translate-x-0.5'"></span>
                                            </button>
                                        </div>
                                    @endforeach
                                    <button type="button" @click="resetParticipantRights(p)" :disabled="busy.mod"
                                        class="text-[11px] font-medium text-indigo-300 hover:text-indigo-200">Reset to the room settings</button>
                                </div>
                            </template>
                            <button type="button" @click="askRemove(p)" :disabled="busy.remove === p.user_id"
                                class="w-full rounded-md px-2 py-1 text-left font-medium text-red-300 ring-1 ring-inset ring-red-500/40 hover:bg-red-500/10 disabled:opacity-60">Remove from class</button>
                        </div>
                    </template>
                </li>
            </template>
        </ul>
    </section>

    {{-- Info + materials --}}
    <section id="panel-info" role="tabpanel" aria-labelledby="panel-tab-info" x-show="tab === 'info'" x-cloak class="min-h-0 flex-1 overflow-y-auto px-4 py-4 text-sm text-gray-300">
        <h2 class="text-base font-semibold text-white">{{ $room->title }}</h2>
        <dl class="mt-3 space-y-2">
            @if ($room->host)
                <div><dt class="text-xs text-gray-500">Host</dt><dd class="text-gray-100">{{ $room->host->name }}</dd></div>
            @endif
            @if ($room->scheduled_at)
                <div>
                    <dt class="text-xs text-gray-500">Scheduled</dt>
                    <dd class="text-gray-100">{{ $room->scheduled_at->format('D, d M Y · H:i') }}@if ($room->endsAt()) - {{ $room->endsAt()->format('H:i') }}@endif</dd>
                </div>
            @endif
            <div><dt class="text-xs text-gray-500">Who can join</dt><dd class="text-gray-100">{{ $room->accessLabel() }}</dd></div>
            @if ($room->category)
                <div><dt class="text-xs text-gray-500">Category</dt><dd class="text-gray-100">{{ $room->category->name }}</dd></div>
            @endif
            @if ($room->course)
                <div><dt class="text-xs text-gray-500">Course</dt><dd class="text-gray-100">{{ $room->course->title }}</dd></div>
            @endif
            <div><dt class="text-xs text-gray-500">Video</dt><dd class="text-gray-100">Our own secure video server</dd></div>
        </dl>

        {{-- Materials --}}
        <div class="mt-4 border-t border-gray-800 pt-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Class materials</h3>
            <template x-if="materials.length === 0">
                <p class="mt-2 text-xs text-gray-500" x-text="isManager ? 'Share slides or worksheets with the class below.' : 'The host has not shared any files yet.'"></p>
            </template>
            <ul class="mt-2 space-y-1.5" role="list">
                <template x-for="m in materials" :key="m.id">
                    <li class="flex items-center gap-2 rounded-lg bg-gray-800/70 px-2 py-1.5">
                        @include('learn.rooms.partials.icon', ['name' => 'document', 'class' => 'h-4 w-4 shrink-0 text-indigo-300'])
                        <a :href="m.url" class="min-w-0 flex-1 truncate text-sm text-gray-100 hover:text-white hover:underline" x-text="m.title" :title="m.name"></a>
                        <span class="shrink-0 text-[11px] text-gray-500" x-text="formatBytes(m.size)"></span>
                        <button type="button" x-show="isManager" @click="openConfirm('material', 'Remove “' + m.title + '”?', 'Learners will no longer be able to download it.', 'Remove', m)"
                            class="shrink-0 rounded p-0.5 text-gray-500 hover:text-red-300" :aria-label="'Remove ' + m.title">
                            @include('learn.rooms.partials.icon', ['name' => 'trash', 'class' => 'h-4 w-4'])
                        </button>
                    </li>
                </template>
            </ul>
            <template x-if="isManager">
                <form class="mt-3 space-y-2" @submit.prevent="uploadMaterial($event)">
                    <label class="block">
                        <span class="sr-only">Title (optional)</span>
                        <input type="text" x-model="upload.title" maxlength="255" placeholder="Title (optional)"
                            class="w-full rounded-lg border-gray-700 bg-gray-800 px-3 py-1.5 text-sm text-white placeholder-gray-500">
                    </label>
                    <label class="block">
                        <span class="sr-only">File</span>
                        <input type="file" required :accept="(cfg.materialExtensions || []).map((e) => '.' + e).join(',')"
                            class="block w-full text-xs text-gray-300 file:mr-2 file:rounded-md file:border-0 file:bg-gray-700 file:px-2 file:py-1 file:text-xs file:font-semibold file:text-white hover:file:bg-gray-600">
                    </label>
                    <p class="text-[11px] text-gray-500" x-text="'Up to ' + (cfg.maxMaterialMb || 50) + ' MB · ' + (cfg.materialExtensions || []).join(', ').toUpperCase()"></p>
                    <p x-show="upload.error" class="text-xs text-red-300" x-text="upload.error" role="alert"></p>
                    <button type="submit" :disabled="busy.upload"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-60">
                        @include('learn.rooms.partials.icon', ['name' => 'upload', 'class' => 'h-4 w-4'])
                        <span x-text="busy.upload ? 'Uploading…' : 'Share file'"></span>
                    </button>
                </form>
            </template>
        </div>

        @if ($descriptionHtml)
            <div class="research-prose mt-4 [overflow-wrap:anywhere] border-t border-gray-800 pt-4 text-sm text-gray-300">{!! $descriptionHtml !!}</div>
        @endif

        <div class="mt-4 border-t border-gray-800 pt-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Tips</h3>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-gray-400">
                <li>Press Enter to send, Shift+Enter for a new line.</li>
                <li>Pin a person to keep them in the main view; switch between speaker and grid view with the layout button.</li>
                <li>If your camera or microphone does not start, check the browser’s site permissions (the lock icon in the address bar).</li>
                <li>If your connection drops, the class reconnects automatically.</li>
            </ul>
        </div>

        @unless ($isGuest)
            <a href="{{ route('learn.rooms.show', $room) }}" class="mt-4 inline-block text-sm font-medium text-indigo-300 hover:text-indigo-200">Open the class page</a>
        @endunless
    </section>
    </div>
</aside>
