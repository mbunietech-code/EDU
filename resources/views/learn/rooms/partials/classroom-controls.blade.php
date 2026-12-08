{{-- Control bar: our own buttons driving our own WebRTC connection. Host tools sit in a popover to fit phones. --}}
@php
    // Phones get slightly smaller buttons so the whole bar fits a 320px screen.
    $btn = 'relative inline-flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-full text-white transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 sm:h-12 sm:w-12';
    $menuItem = 'flex w-full items-center gap-2 px-3 py-2 text-left text-gray-100 hover:bg-gray-700 disabled:cursor-not-allowed disabled:text-gray-500';
@endphp
{{-- Desktop in a call: floats over the video and slides away; the mouse at the bottom edge brings it back. --}}
<nav x-ref="controlBar" class="shrink-0 border-t border-gray-800 px-2 py-2 transition-transform duration-300 ease-out sm:py-3" aria-label="Call controls"
    :class="autoHide ? ('absolute inset-x-0 bottom-0 z-30 bg-gray-900/90 backdrop-blur ' + (chrome.bar ? 'translate-y-0' : 'translate-y-full')) : 'bg-gray-900'"
    @mouseenter="barHover = true; showBar()" @mouseleave="barHover = false; scheduleBarHide()"
    @focusin="showBar()" @focusout="scheduleBarHide()"
    style="padding-bottom: max(0.5rem, env(safe-area-inset-bottom));">
    <div class="mx-auto flex max-w-4xl items-center justify-center gap-1 sm:gap-3">
        {{-- Microphone --}}
        <button type="button" @click="toggleMic()" class="{{ $btn }}" :disabled="mediaBusy.mic"
            :class="!inCall || !canUseMic ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : (media.mic ? 'bg-gray-700 hover:bg-gray-600' : 'bg-red-600 hover:bg-red-500')"
            :aria-disabled="(!inCall || !canUseMic).toString()"
            :aria-pressed="(inCall && media.mic).toString()"
            :aria-label="!canUseMic ? 'Microphone not allowed by the host' : (media.mic ? 'Turn microphone off' : 'Turn microphone on')"
            :title="!canUseMic ? mediaLockedText : (media.mic ? 'Turn microphone off' : 'Turn microphone on')">
            <span x-show="!media.mic">@include('learn.rooms.partials.icon', ['name' => 'mic-off'])</span>
            <span x-show="media.mic" x-cloak>@include('learn.rooms.partials.icon', ['name' => 'mic'])</span>
        </button>

        {{-- Camera (+ a small button on it to change the background) --}}
        <div class="relative shrink-0">
        <button type="button" @click="toggleCamera()" class="{{ $btn }}" :disabled="mediaBusy.cam"
            :class="!inCall || !canUseCam ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : (media.cam ? 'bg-gray-700 hover:bg-gray-600' : 'bg-red-600 hover:bg-red-500')"
            :aria-disabled="(!inCall || !canUseCam).toString()"
            :aria-pressed="(inCall && media.cam).toString()"
            :aria-label="!canUseCam ? 'Camera not allowed by the host' : (media.cam ? 'Turn camera off' : 'Turn camera on')"
            :title="!canUseCam ? mediaLockedText : (media.cam ? 'Turn camera off' : 'Turn camera on')">
            <span x-show="!media.cam">@include('learn.rooms.partials.icon', ['name' => 'camera-off'])</span>
            <span x-show="media.cam" x-cloak>@include('learn.rooms.partials.icon', ['name' => 'camera'])</span>
        </button>
        <button type="button" @click="openBackground()"
            class="absolute -bottom-1 -right-1 flex h-5 w-5 items-center justify-center rounded-full bg-gray-900 text-[11px] ring-2 ring-gray-700 hover:bg-indigo-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500"
            :class="bg.mode !== 'none' ? 'ring-indigo-500' : ''"
            aria-label="Change your camera background" title="Change background">✨</button>
        </div>

        {{-- Switch camera: front / back on a phone, the next camera on a computer (only with 2+ cameras) --}}
        <button type="button" @click="switchCamera()" class="{{ $btn }}" x-show="camSwitch.count > 1" x-cloak
            :disabled="camSwitch.busy || mediaBusy.cam"
            :class="!inCall || !canUseCam ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : 'bg-gray-700 hover:bg-gray-600'"
            :aria-disabled="(!inCall || !canUseCam).toString()"
            :aria-busy="camSwitch.busy.toString()"
            :aria-label="canHover ? 'Switch to the next camera' : (camSwitch.facing === 'environment' ? 'Switch to the front camera' : 'Switch to the back camera')"
            :title="!canUseCam ? mediaLockedText : (canHover ? 'Switch camera' : (camSwitch.facing === 'environment' ? 'Switch to the front camera' : 'Switch to the back camera'))">
            <span :class="camSwitch.busy ? 'opacity-50' : ''">@include('learn.rooms.partials.icon', ['name' => 'camera-switch'])</span>
        </button>

        {{-- Share screen (hidden where the browser cannot share) --}}
        <button type="button" @click="toggleShare()" class="{{ $btn }}" x-show="screenShareSupported" :disabled="mediaBusy.screen"
            :class="!inCall || !canShare ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : (media.screen ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-gray-700 hover:bg-gray-600')"
            :aria-disabled="(!inCall || !canShare).toString()"
            :aria-pressed="media.screen.toString()"
            :aria-label="!canShare ? 'Screen sharing not allowed by the host' : (media.screen ? 'Stop sharing your screen' : 'Share your screen')"
            :title="!canShare ? 'The host has not allowed participants to share their screen' : (media.screen ? 'Stop sharing your screen' : 'Share your screen, a window or a tab')">
            @include('learn.rooms.partials.icon', ['name' => 'screen'])
        </button>

        {{-- Raise hand (the host runs the class, so only participants get it) --}}
        <template x-if="!isManager">
            <button type="button" @click="toggleHand()" class="{{ $btn }}" :disabled="handBusy"
                :class="!inCall ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : (myHandRaised ? 'bg-amber-500 text-gray-950 hover:bg-amber-400' : 'bg-gray-700 hover:bg-gray-600')"
                :aria-disabled="(!inCall).toString()"
                :aria-pressed="myHandRaised.toString()"
                :aria-label="myHandRaised ? 'Lower your hand' : 'Raise your hand'"
                :title="myHandRaised ? 'Lower your hand' : 'Raise your hand'">
                @include('learn.rooms.partials.icon', ['name' => 'hand'])
            </button>
        </template>

        {{-- Loud speaker: everyone else louder --}}
        <button type="button" @click="speakerTap()" class="{{ $btn }}"
            :class="silenced ? 'bg-red-600 hover:bg-red-500' : (loud ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-gray-700 hover:bg-gray-600')"
            :aria-pressed="(loud || silenced).toString()"
            :aria-label="silenced ? 'Class sound is off (tap 3 times to hear again)' : (loud ? 'Loud speaker on (tap for normal volume; tap 3 times to silence the class)' : 'Loud speaker: make everyone louder (tap 3 times to silence the class)')"
            :title="silenced ? 'Class sound is off (tap 3 times to hear again)' : (loud ? 'Loud speaker on (tap for normal volume; tap 3 times to silence the class)' : 'Loud speaker: make everyone louder (tap 3 times to silence the class)')">
            <span x-show="!silenced">@include('learn.rooms.partials.icon', ['name' => 'speaker'])</span>
            <span x-show="silenced" x-cloak>@include('learn.rooms.partials.icon', ['name' => 'speaker-off'])</span>
            <span x-show="loud && !silenced" x-cloak class="absolute -bottom-1 rounded bg-gray-900 px-1 text-[9px] font-bold leading-tight text-indigo-200">LOUD</span>
            <span x-show="silenced" x-cloak class="absolute -bottom-1 rounded bg-gray-900 px-1 text-[9px] font-bold leading-tight text-red-200">MUTED</span>
        </button>

        {{-- Reactions --}}
        <div class="relative" x-data="{ open: false }" @keydown.escape.stop="open = false; $refs.reactToggle.focus()" @click.outside="open = false">
            <button type="button" x-ref="reactToggle" @click="inCall && (open = !open)" class="{{ $btn }}"
                :class="!inCall ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : (open ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-gray-700 hover:bg-gray-600')"
                :aria-disabled="(!inCall).toString()" :aria-expanded="open.toString()" aria-haspopup="menu"
                aria-label="Send a reaction" title="Reactions">
                @include('learn.rooms.partials.icon', ['name' => 'smile'])
            </button>
            <div x-show="open" x-transition.origin.bottom x-cloak role="menu" aria-label="Reactions"
                class="absolute bottom-full left-1/2 z-30 mb-2 flex -translate-x-1/2 gap-1 rounded-full bg-gray-800 p-1.5 shadow-xl ring-1 ring-gray-700">
                <template x-for="emoji in reactions" :key="emoji">
                    <button type="button" role="menuitem" @click="react(emoji)"
                        class="flex h-10 w-10 items-center justify-center rounded-full text-2xl transition hover:scale-110 hover:bg-gray-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500"
                        :aria-label="'React ' + emoji" x-text="emoji"></button>
                </template>
            </div>
        </div>

        {{-- Captions --}}
        <button type="button" @click="openCaptions()" class="{{ $btn }} hidden sm:inline-flex"
            :class="captions.lang ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-gray-700 hover:bg-gray-600'"
            :aria-pressed="(!!captions.lang).toString()" aria-label="Captions and transcript" title="Captions (CC)">
            <span class="text-xs font-bold tracking-wide">CC</span>
        </button>

        {{-- Whiteboard (host opens it for everyone) --}}
        <template x-if="isManager">
            <button type="button" @click="toggleBoard()" class="{{ $btn }} hidden sm:inline-flex" :disabled="boardBusy !== null"
                :class="!inCall ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : (board.active ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-gray-700 hover:bg-gray-600')"
                :aria-disabled="(!inCall).toString()" :aria-pressed="board.active.toString()"
                :aria-label="board.active ? 'Close the whiteboard' : 'Open the whiteboard'"
                :title="board.active ? 'Close the whiteboard' : 'Whiteboard'">
                @include('learn.rooms.partials.icon', ['name' => 'pencil'])
            </button>
        </template>

        {{-- Layout --}}
        <button type="button" @click="setLayout(layout === 'grid' ? 'speaker' : 'grid')" class="{{ $btn }} hidden sm:inline-flex"
            :class="!inCall ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : 'bg-gray-700 hover:bg-gray-600'"
            :aria-disabled="(!inCall).toString()"
            :aria-label="layout === 'grid' ? 'Switch to speaker view' : 'Switch to grid view'"
            :title="layout === 'grid' ? 'Speaker view' : 'Grid view'">
            <span x-show="layout !== 'grid'">@include('learn.rooms.partials.icon', ['name' => 'grid'])</span>
            <span x-show="layout === 'grid'" x-cloak>@include('learn.rooms.partials.icon', ['name' => 'speaker-view'])</span>
        </button>

        {{-- Record (host): server recording when available, otherwise recorded by this browser --}}
        <template x-if="isManager">
            <button type="button" @click="toggleRecord()" class="{{ $btn }} hidden sm:inline-flex"
                :disabled="rec.starting || rec.uploading || recordingBusy"
                :class="(rec.active || (provider.supportsRecording && room.is_recording)) ? 'bg-red-600 hover:bg-red-500'
                    : (!inCall || rec.uploading ? 'bg-gray-800 text-gray-500 cursor-not-allowed' : 'bg-gray-700 hover:bg-gray-600')"
                :aria-pressed="(rec.active || (provider.supportsRecording && room.is_recording)).toString()"
                :aria-label="recordLabel" :title="recordLabel">
                @include('learn.rooms.partials.icon', ['name' => 'record'])
                <span x-show="rec.active || (provider.supportsRecording && room.is_recording)" x-cloak
                    class="absolute -right-0.5 -top-0.5 h-3 w-3 animate-pulse rounded-full bg-white ring-2 ring-red-600" aria-hidden="true"></span>
                <span x-show="rec.uploading" x-cloak class="absolute -bottom-1 rounded bg-gray-900 px-1 text-[9px] font-semibold tabular-nums text-white" x-text="rec.progress + '%'"></span>
            </button>
        </template>

        {{-- Chat --}}
        <button type="button" @click="togglePanel('chat')" class="{{ $btn }}"
            :class="panelVisible && tab === 'chat' ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-gray-700 hover:bg-gray-600'"
            :aria-pressed="(panelVisible && tab === 'chat').toString()"
            :aria-label="unread.chat > 0 ? 'Chat, ' + unread.chat + ' unread' : 'Chat'" title="Chat">
            @include('learn.rooms.partials.icon', ['name' => 'chat'])
            <span x-show="unreadTotal > 0" x-cloak aria-hidden="true"
                class="absolute -right-0.5 -top-0.5 min-w-[1.1rem] rounded-full bg-red-600 px-1 text-[10px] font-semibold leading-[1.1rem] text-white"
                x-text="unreadTotal > 99 ? '99+' : unreadTotal"></span>
        </button>

        {{-- More: layout (phones), devices, full screen --}}
        <div class="relative" x-data="{ open: false }" @keydown.escape.stop="open = false; $refs.moreToggle.focus()" @click.outside="open = false">
            <button type="button" x-ref="moreToggle" @click="open = !open" class="{{ $btn }} bg-gray-700 hover:bg-gray-600"
                :aria-expanded="open.toString()" aria-haspopup="menu" aria-label="More options" title="More options">
                @include('learn.rooms.partials.icon', ['name' => 'cog'])
            </button>
            <div x-show="open" x-transition.origin.bottom x-cloak role="menu" aria-label="More options"
                class="absolute bottom-full right-0 z-30 mb-2 max-h-[70vh] w-60 max-w-[calc(100vw-1rem)] overflow-y-auto overscroll-contain rounded-lg bg-gray-800 py-1 text-sm shadow-xl ring-1 ring-gray-700 sm:right-1/2 sm:translate-x-1/2">
                <template x-if="isManager && guests && guests.enabled">
                    <button type="button" role="menuitem" @click="guests.link ? copyGuestLink() : setGuestLink(true); open = false" :disabled="guestBusy !== null" class="{{ $menuItem }}">
                        <span class="w-5 text-center" aria-hidden="true">🔗</span>
                        <span x-text="guests.link ? 'Copy guest invite link' : 'Invite guests (create link)'"></span>
                    </button>
                </template>
                <button type="button" role="menuitem" x-show="mini.supported" @click="toggleMini(); open = false" :disabled="!inCall" class="{{ $menuItem }}">
                    @include('learn.rooms.partials.icon', ['name' => 'mini'])
                    <span class="flex-1" x-text="mini.active ? 'Close mini window' : 'Mini window'"></span>
                    <span x-show="!mini.active" class="text-[11px] text-gray-400">stay live</span>
                </button>
                <button type="button" role="menuitemcheckbox" x-show="mini.supported" :aria-checked="mini.auto.toString()" @click="toggleMiniAuto()" class="{{ $menuItem }} pl-10 text-xs">
                    <span class="flex-1">Open it by itself when I switch app</span>
                    <span class="font-semibold" :class="mini.auto ? 'text-emerald-300' : 'text-gray-400'" x-text="mini.auto ? 'On' : 'Off'"></span>
                </button>
                <button type="button" role="menuitem" @click="openCaptions(); open = false" class="{{ $menuItem }}">
                    <span class="w-5 text-center text-[10px] font-bold" aria-hidden="true">CC</span>
                    <span class="flex-1">Captions &amp; transcript</span>
                    <span x-show="captions.lang" class="text-xs text-emerald-300" x-text="captionLangLabel"></span>
                </button>
                <button type="button" role="menuitem" @click="openDevices(); open = false" class="{{ $menuItem }}">
                    @include('learn.rooms.partials.icon', ['name' => 'adjustments'])
                    Camera, microphone &amp; speaker
                </button>
                <button type="button" role="menuitem" @click="setLayout(layout === 'grid' ? 'speaker' : 'grid'); open = false" :disabled="!inCall" class="{{ $menuItem }} sm:hidden">
                    @include('learn.rooms.partials.icon', ['name' => 'grid'])
                    <span x-text="layout === 'grid' ? 'Speaker view' : 'Grid view'"></span>
                </button>
                <button type="button" role="menuitem" x-show="inCall && layout === 'speaker' && !board.active && filmstripTiles.length" @click="toggleStrip(); open = false" class="{{ $menuItem }}">
                    @include('learn.rooms.partials.icon', ['name' => 'users'])
                    <span x-text="stripOpen ? 'Hide other cameras' : 'Show other cameras'"></span>
                </button>
                <button type="button" role="menuitem" x-show="fullscreenSupported" @click="toggleFullscreen(); open = false" class="{{ $menuItem }}">
                    @include('learn.rooms.partials.icon', ['name' => 'expand'])
                    <span x-text="isFullscreen ? 'Exit full screen' : 'Full screen'"></span>
                </button>
                <button type="button" role="menuitem" x-show="pinnedId" @click="pinnedId = null; open = false; $nextTick(() => attachVideos())" class="{{ $menuItem }}">
                    @include('learn.rooms.partials.icon', ['name' => 'pin'])
                    Unpin
                </button>
            </div>
        </div>

        {{-- Host tools --}}
        <template x-if="isManager">
            <div class="relative" x-data="{ open: false }" @keydown.escape.stop="open = false; $refs.hostToggle.focus()" @click.outside="open = false">
                <button type="button" x-ref="hostToggle" @click="open = !open" class="{{ $btn }}"
                    :class="room.is_recording ? 'bg-red-600 hover:bg-red-500' : 'bg-gray-700 hover:bg-gray-600'"
                    :aria-expanded="open.toString()" aria-haspopup="menu" aria-label="Host tools" title="Host tools">
                    @include('learn.rooms.partials.icon', ['name' => 'dots'])
                    <span x-show="room.is_recording" class="absolute -right-0.5 -top-0.5 h-3 w-3 animate-pulse rounded-full bg-red-500 ring-2 ring-gray-900" aria-hidden="true"></span>
                </button>
                <div x-show="open" x-transition.origin.bottom x-cloak role="menu" aria-label="Host tools"
                    class="absolute bottom-full right-0 z-30 mb-2 max-h-[70vh] w-72 max-w-[calc(100vw-1rem)] overflow-y-auto overscroll-contain rounded-lg bg-gray-800 py-1 text-sm shadow-xl ring-1 ring-gray-700 sm:right-1/2 sm:translate-x-1/2">
                    <button type="button" role="menuitem" @click="toggleRecord(); open = false" :disabled="!inCall || rec.starting || rec.uploading || recordingBusy" class="{{ $menuItem }} sm:hidden">
                        @include('learn.rooms.partials.icon', ['name' => 'record', 'class' => 'h-5 w-5 text-red-400'])
                        <span x-text="recordLabel"></span>
                    </button>
                    {{-- Recording size (browser recording): smaller files for long classes --}}
                    <template x-if="!provider.supportsRecording">
                        <div class="px-3 pb-2 pt-1">
                            <p class="text-[11px] uppercase tracking-wide text-gray-500">Recording quality</p>
                            <template x-for="p in recPresets" :key="p.key">
                                <button type="button" role="menuitemradio" :aria-checked="(recQuality === p.key).toString()"
                                    @click="setRecQuality(p.key)" :disabled="rec.active"
                                    class="mt-1 flex w-full items-center justify-between rounded-md px-2 py-1 text-left text-xs hover:bg-gray-700 disabled:opacity-50"
                                    :class="recQuality === p.key ? 'bg-gray-700 text-white' : 'text-gray-300'">
                                    <span x-text="p.label"></span>
                                    <span class="text-gray-400" x-text="'≈ ' + p.mbPerHour + ' MB / hour'"></span>
                                </button>
                            </template>
                        </div>
                    </template>
                    {{-- Guest link (only when an admin turned guest links on) --}}
                    <template x-if="guests && guests.enabled">
                        <div class="border-b border-gray-700 px-3 pb-2 pt-1">
                            <p class="text-[11px] uppercase tracking-wide text-gray-500">Guest link (no account needed)</p>
                            <template x-if="!guests.link">
                                <button type="button" @click="setGuestLink(true)" :disabled="guestBusy !== null"
                                    class="mt-1 w-full rounded-md bg-indigo-600 px-2 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50">Create guest link</button>
                            </template>
                            <template x-if="guests.link">
                                <div class="mt-1 space-y-1">
                                    <button type="button" @click="copyGuestLink()"
                                        class="w-full truncate rounded-md bg-gray-700 px-2 py-1.5 text-left text-xs text-gray-100 hover:bg-gray-600" :title="guests.link">
                                        📋 Copy link
                                    </button>
                                    <button type="button" role="menuitemcheckbox" :aria-checked="(!!guests.waiting_room).toString()"
                                        @click="setGuestWaitingRoom(!guests.waiting_room)" :disabled="guestBusy !== null"
                                        class="flex w-full items-center justify-between rounded-md px-2 py-1 text-xs text-gray-200 hover:bg-gray-700 disabled:opacity-50">
                                        <span>Waiting room (I let guests in)</span>
                                        <span class="font-semibold" :class="guests.waiting_room ? 'text-emerald-300' : 'text-gray-400'" x-text="guests.waiting_room ? 'On' : 'Off'"></span>
                                    </button>
                                    <button type="button" @click="setGuestLink(false)" :disabled="guestBusy !== null"
                                        class="w-full rounded-md px-2 py-1 text-left text-xs text-red-300 hover:bg-gray-700 disabled:opacity-50">Turn off the link</button>
                                </div>
                            </template>
                        </div>
                    </template>
                    <button type="button" role="menuitem" @click="toggleBoard(); open = false" :disabled="!inCall || boardBusy !== null" class="{{ $menuItem }} sm:hidden">
                        @include('learn.rooms.partials.icon', ['name' => 'pencil'])
                        <span x-text="board.active ? 'Close the whiteboard' : 'Open the whiteboard'"></span>
                    </button>
                    <button type="button" role="menuitem" @click="muteEveryone('audio'); open = false" :disabled="room.status !== 'live' || busy.mod" class="{{ $menuItem }}">
                        @include('learn.rooms.partials.icon', ['name' => 'speaker-off'])
                        Mute everyone
                    </button>
                    <button type="button" role="menuitem" @click="muteEveryone('video'); open = false" :disabled="room.status !== 'live' || busy.mod" class="{{ $menuItem }}">
                        @include('learn.rooms.partials.icon', ['name' => 'camera-off'])
                        Turn all cameras off
                    </button>
                    <div class="my-1 border-t border-gray-700"></div>
                    <button type="button" role="menuitemcheckbox" :aria-checked="room.allow_participant_media.toString()"
                        @click="setRoomMedia('allow_participant_media', !room.allow_participant_media)" :disabled="busy.mod" class="{{ $menuItem }}">
                        @include('learn.rooms.partials.icon', ['name' => 'mic'])
                        <span class="flex-1">Participants may use mic &amp; camera</span>
                        <span class="text-xs font-semibold" :class="room.allow_participant_media ? 'text-emerald-300' : 'text-gray-400'" x-text="room.allow_participant_media ? 'On' : 'Off'"></span>
                    </button>
                    <button type="button" role="menuitemcheckbox" :aria-checked="room.allow_screen_share.toString()"
                        @click="setRoomMedia('allow_screen_share', !room.allow_screen_share)" :disabled="busy.mod" class="{{ $menuItem }}">
                        @include('learn.rooms.partials.icon', ['name' => 'screen'])
                        <span class="flex-1">Participants may share screen</span>
                        <span class="text-xs font-semibold" :class="room.allow_screen_share ? 'text-emerald-300' : 'text-gray-400'" x-text="room.allow_screen_share ? 'On' : 'Off'"></span>
                    </button>
                    <button type="button" role="menuitemcheckbox" :aria-checked="room.is_locked.toString()"
                        @click="toggleLock(); open = false" :disabled="busy.mod" class="{{ $menuItem }}">
                        <span x-show="!room.is_locked">@include('learn.rooms.partials.icon', ['name' => 'lock'])</span>
                        <span x-show="room.is_locked" x-cloak>@include('learn.rooms.partials.icon', ['name' => 'unlock'])</span>
                        <span x-text="room.is_locked ? 'Unlock the room' : 'Lock the room (no new people)'"></span>
                    </button>
                </div>
            </div>
        </template>

        {{-- Leave --}}
        <button type="button" @click="leaveCall()" x-show="inCall || state === 'reconnecting'" x-cloak
            class="inline-flex h-11 shrink-0 items-center justify-center gap-1.5 rounded-full bg-red-600 px-4 text-sm font-semibold text-white hover:bg-red-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-500 sm:h-12"
            aria-label="Leave the class" title="Leave the class">
            @include('learn.rooms.partials.icon', ['name' => 'leave'])
            <span class="hidden sm:inline">Leave</span>
        </button>
    </div>
</nav>

{{-- Device settings --}}
<div x-show="devices.open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="devices-title"
    @keydown.escape.window="devices.open = false">
    <div class="fixed inset-0 bg-black/60" @click="devices.open = false" aria-hidden="true"></div>
    <div class="relative w-full max-w-md rounded-xl bg-gray-900 p-5 text-sm text-gray-200 shadow-2xl ring-1 ring-gray-700">
        <h2 id="devices-title" class="text-base font-semibold text-white">Camera, microphone &amp; speaker</h2>
        <p class="mt-1 text-xs text-gray-400" x-show="!inCall">Join the class to switch devices during the call.</p>
        <div class="mt-4 space-y-3">
            <label class="block">
                <span class="text-xs text-gray-400">Camera</span>
                <select class="mt-1 w-full rounded-lg border-gray-700 bg-gray-800 text-sm text-white" x-model="devices.cam" @change="switchDevice('videoinput', devices.cam)" :disabled="!inCall || !devices.cams.length">
                    <template x-if="!devices.cams.length"><option value="">No camera found</option></template>
                    <template x-for="d in devices.cams" :key="d.id"><option :value="d.id" x-text="d.label"></option></template>
                </select>
            </label>
            <label class="block">
                <span class="text-xs text-gray-400">Microphone</span>
                <select class="mt-1 w-full rounded-lg border-gray-700 bg-gray-800 text-sm text-white" x-model="devices.mic" @change="switchDevice('audioinput', devices.mic)" :disabled="!inCall || !devices.mics.length">
                    <template x-if="!devices.mics.length"><option value="">No microphone found</option></template>
                    <template x-for="d in devices.mics" :key="d.id"><option :value="d.id" x-text="d.label"></option></template>
                </select>
            </label>
            <label class="block" x-show="devices.speakers.length">
                <span class="text-xs text-gray-400">Speaker</span>
                <select class="mt-1 w-full rounded-lg border-gray-700 bg-gray-800 text-sm text-white" x-model="devices.speaker" @change="switchDevice('audiooutput', devices.speaker)" :disabled="!inCall">
                    <template x-for="d in devices.speakers" :key="d.id"><option :value="d.id" x-text="d.label"></option></template>
                </select>
            </label>
            <p class="text-xs text-gray-500">Device names appear after you allow the camera or microphone once.</p>
        </div>

        <div class="mt-5 flex justify-end">
            <button type="button" @click="devices.open = false" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-900 hover:bg-gray-100">Done</button>
        </div>
    </div>
</div>

{{-- Camera background: its own dialog, with a preview of my camera --}}
<div x-show="bgOpen" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="bg-title"
    @keydown.escape.window="bgOpen = false">
    <div class="fixed inset-0 bg-black/60" @click="bgOpen = false" aria-hidden="true"></div>
    <div class="relative w-full max-w-md rounded-xl bg-gray-900 p-5 text-sm text-gray-200 shadow-2xl ring-1 ring-gray-700">
        <h2 id="bg-title" class="text-base font-semibold text-white">Camera background</h2>
        <div class="mt-3 aspect-video overflow-hidden rounded-lg bg-gray-800">
            <video x-show="media.cam" :data-tile-id="viewer.identity + ':camera'" autoplay playsinline muted
                class="h-full w-full object-cover" :class="mirrorSelf ? '-scale-x-100' : ''" aria-label="Preview of your camera"></video>
            <div x-show="!media.cam" class="flex h-full flex-col items-center justify-center gap-2 p-4 text-center">
                <p class="text-gray-300" x-text="inCall ? 'Your camera is off.' : 'Join the class to see a preview.'"></p>
                <button type="button" x-show="inCall && canUseCam" @click="setCam(true)" :disabled="mediaBusy.cam"
                    class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500 disabled:opacity-50">Turn camera on</button>
            </div>
        </div>
        <div class="mt-4">
            @include('learn.rooms.partials.classroom-background-picker')
        </div>
        <div class="mt-5 flex justify-end">
            <button type="button" @click="bgOpen = false" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-900 hover:bg-gray-100">Done</button>
        </div>
    </div>
</div>

{{-- Captions: the language I speak, showing captions, and the transcript --}}
<div x-show="captions.open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center" role="dialog" aria-modal="true" aria-labelledby="captions-title"
    @keydown.escape.window="captions.open = false">
    <div class="fixed inset-0 bg-black/60" @click="captions.open = false" aria-hidden="true"></div>
    <div class="relative max-h-[90vh] w-full max-w-md overflow-y-auto rounded-xl bg-gray-900 p-5 text-sm text-gray-200 shadow-2xl ring-1 ring-gray-700">
        <h2 id="captions-title" class="text-base font-semibold text-white">Captions &amp; transcript</h2>

        <p class="mt-4 text-xs text-gray-400">Caption my speech: the language I speak</p>
        <div class="mt-2 grid grid-cols-2 gap-2" role="radiogroup" aria-label="The language I speak">
            <button type="button" role="radio" @click="setCaptionLang('')" :aria-checked="(!captions.lang).toString()"
                class="rounded-lg px-3 py-2 text-left ring-1"
                :class="!captions.lang ? 'bg-gray-700 text-white ring-indigo-500' : 'bg-gray-800 text-gray-300 ring-gray-700 hover:bg-gray-700'">Off</button>
            <template x-for="l in captionLangs" :key="l.code">
                <button type="button" role="radio" @click="setCaptionLang(l.code)" :aria-checked="(captions.lang === l.code).toString()"
                    class="rounded-lg px-3 py-2 text-left ring-1"
                    :class="captions.lang === l.code ? 'bg-indigo-600 text-white ring-indigo-500' : 'bg-gray-800 text-gray-300 ring-gray-700 hover:bg-gray-700'"
                    x-text="l.label"></button>
            </template>
        </div>
        <p x-show="captions.lang && !media.mic" x-cloak class="mt-2 text-xs text-amber-300">Turn your microphone on. Your words are captioned while it is on.</p>
        <p x-show="captions.error" x-cloak class="mt-2 text-xs text-red-400" role="alert" x-text="captions.error"></p>

        <label class="mt-4 flex items-center justify-between gap-3 rounded-lg bg-gray-800 px-3 py-2">
            <span>Show captions on screen</span>
            <input type="checkbox" x-model="captions.show" class="rounded border-gray-600 bg-gray-900 text-indigo-500 focus:ring-indigo-500">
        </label>

        <button type="button" @click="downloadTranscript()"
            class="mt-3 w-full rounded-lg bg-gray-800 px-3 py-2 text-left hover:bg-gray-700">
            ⬇ Download transcript (<span x-text="transcript.length"></span> lines)
        </button>

        <p class="mt-4 text-[11px] text-gray-500">Each person picks the language they speak. Your browser turns your speech into text
            (Chrome and Edge use Google's speech service, Safari uses Apple's) and the text is shown to everyone in the class.
            Firefox does not support captions.</p>

        <div class="mt-5 flex justify-end">
            <button type="button" @click="captions.open = false" class="rounded-lg bg-white px-4 py-2 text-sm font-semibold text-gray-900 hover:bg-gray-100">Done</button>
        </div>
    </div>
</div>
