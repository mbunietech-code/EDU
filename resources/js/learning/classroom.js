/**
 * Live classroom page (learn.rooms.live) — our own WebRTC classroom on the
 * self-hosted LiveKit SFU. No third-party video service or iframe: the
 * browser captures camera / microphone / screen with getUserMedia() and
 * getDisplayMedia() (through livekit-client) and exchanges media with our
 * SFU over WSS + WebRTC, with our coturn server as TURN fallback.
 *
 * Laravel stays the authority. It issues a short-lived token carrying this
 * user's exact publish rights; host actions (mute, rights, remove, lock,
 * record, end) are POSTed to Laravel, which executes them on the SFU. Chat /
 * Q&A are stored by Laravel; data messages on the SFU only nudge clients to
 * refresh the feed instantly (the feed is also polled as a fallback).
 *
 * Used as x-data="learnClassroom(@js($config))". Config (LiveRoomController::classroomConfig):
 *   urls: { room, rooms, join, token, presence, leave, feed,
 *           messages: { store, answer (__ID__), destroy (__ID__) },
 *           studio?: { show, start, end, announce, lock, media, muteAll, recordingStart, recordingStop,
 *                      materials, materialDestroy (__ID__), remove / permissions / mute (__ID__ = user id) } }
 *   room: { id, title, status, …, allow_participant_media, allow_screen_share, is_locked, is_recording }
 *   viewer: { id, name, is_manager, identity }
 *   provider: { label, configured, supportsRecording, setupWarning }
 *   materials: [...], pollMs, presenceMs, maxMessageLength, maxMaterialMb, materialExtensions
 *
 * All user-generated text is rendered with x-text by the templates.
 */

const MAX_BACKOFF_MS = 60000;
const MAX_REJOIN_ATTEMPTS = 5;
/** Browser recording presets: size per hour ≈ (video + audio) bits/s × 3600 / 8. */
const REC_PRESETS = {
    standard: { label: 'Standard (720p)', width: 1280, height: 720, fps: 24, video: 800000, audio: 64000 },
    small: { label: 'Small (480p)', width: 854, height: 480, fps: 15, video: 400000, audio: 48000 },
};
const recMbPerHour = (p) => Math.round(((p.video + p.audio) * 3600) / 8 / 1e6);
const CONNECT_TIMEOUT_MS = 20000;
import {
    BOARD_COLOURS, ERASER_SIZE, PEN_COLOURS, PEN_SIZES,
    CLOSED_SHAPES, SHAPES, TEXT_MAX, addPoint, drawStroke, fitBoard, isValidStroke, newStrokeId, paintBoard, recogniseShape, shapePoints, toBoard,
} from './whiteboard.js';
import { linkify } from './linkify.js';

const DATA_TOPIC = 'classroom';
/** Live whiteboard pen movements (the saved strokes come from Laravel). */
const BOARD_TOPIC = 'board';
const BOARD_SEND_MS = 60;
/**
 * Reactions travel peer-to-peer over the SFU (they are fleeting, nothing is
 * stored). Only these emoji are ever shown; the sender's name comes from the
 * SFU participant (set by our signed token), never from the packet.
 */
const REACTION_TOPIC = 'reaction';
const REACTIONS = ['👍', '👏', '❤️', '😂', '🎉', '😮'];
const REACTION_GAP_MS = 700;
/**
 * Live captions: each speaker's own browser turns their speech into text
 * (the Web Speech API — Google's service in Chrome/Edge, Apple's in Safari)
 * and sends the text to everyone over the SFU. Nothing is stored on a server;
 * each viewer can download the transcript they received.
 */
const CAPTION_TOPIC = 'caption';
const CAPTION_LANGS = [
    { code: 'en-US', label: 'English' },
    { code: 'sw-TZ', label: 'Kiswahili' },
    { code: 'zh-CN', label: '中文 (Chinese)' },
];
const CAPTION_MAX = 300;
/** Loud speaker: everyone else's voices ×3 (about +10 dB), held below clipping by a limiter. */
const LOUD_GAIN = 3;
const CAPTION_SHOW_MS = 7000;

/** livekit-client is only downloaded when someone actually joins a call. */
let livekitModule = null;
function loadLiveKit() {
    if (!livekitModule) {
        livekitModule = import('livekit-client').catch((e) => {
            livekitModule = null;
            throw e;
        });
    }
    return livekitModule;
}

/** Background blur / virtual background (MediaPipe) — only downloaded when someone picks one. */
let processorsModule = null;
function loadProcessors() {
    if (!processorsModule) {
        processorsModule = import('@livekit/track-processors').catch((e) => {
            processorsModule = null;
            throw e;
        });
    }
    return processorsModule;
}

function csrfToken() {
    return document.querySelector('meta[name=csrf-token]')?.content || '';
}

function jsonHeaders() {
    return {
        'X-CSRF-TOKEN': csrfToken(),
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
}

/** First human-readable error from a Laravel JSON error body. */
function errorMessage(data, fallback) {
    if (data && data.errors && typeof data.errors === 'object') {
        const first = Object.values(data.errors)[0];
        if (Array.isArray(first) && first.length) return String(first[0]);
    }
    if (data && typeof data.message === 'string' && data.message) return data.message;

    return fallback;
}

async function readJson(response) {
    try {
        return await response.json();
    } catch (e) {
        return null;
    }
}

function formatBytes(bytes) {
    const n = Number(bytes) || 0;
    if (n < 1024) return n + ' B';
    if (n < 1024 * 1024) return (n / 1024).toFixed(0) + ' KB';
    return (n / (1024 * 1024)).toFixed(1) + ' MB';
}

window.learnClassroom = (cfg = {}) => {
    // LiveKit objects stay outside Alpine's reactive proxy on purpose.
    // lastMedia: my mic / camera just before the connection closed (restored after a reconnect or a room move).
    // localTracks: every track I published on this connection. keptScreen: my screen share, kept running
    // while the call reconnects after a network drop and published again afterwards.
    const lk = { mod: null, room: null, intentional: false, refreshFrame: null, bgProcessor: null, lastMedia: { mic: false, cam: false }, shapeObserver: null, localTracks: new Set(), keptScreen: [] };
    // Speech recognition for my own captions (outside Alpine).
    const cap = { rec: null, running: false, lastInterim: 0, restart: null };
    // Browser recording internals (MediaRecorder, captured streams, audio mixer).
    const recorder = { mr: null, chunks: [], display: null, ctx: null, dest: null, mics: new WeakSet() };
    // Whiteboard canvas and strokes, also outside Alpine (thousands of points).
    const wb = {
        canvas: null, ctx: null, box: null, observer: null, base: null, baseCtx: null, rect: null,
        strokes: [], lastId: 0, version: -1, loading: false, reloadAgain: false,
        pending: [], live: {}, drawing: null, sendFrom: 0, sendTimer: null, frame: null, lastFetch: 0,
    };

    return {
    cfg,
    urls: cfg.urls || {},
    room: { ...(cfg.room || {}) },
    viewer: cfg.viewer || {},
    provider: cfg.provider || {},
    isManager: !!(cfg.viewer && cfg.viewer.is_manager),
    materials: Array.isArray(cfg.materials) ? cfg.materials : [],

    // waiting | prejoin | joining | in_call | reconnecting | ended | removed | error
    state: 'waiting',
    hasLeft: false,
    // Guests (and links with ?join=1) go straight into the call once it is live — no extra Join click.
    // ?live=1 (an answered video help call) also goes straight in, camera and microphone on.
    autoJoin: !!(cfg.viewer && cfg.viewer.is_guest)
        || (typeof window !== 'undefined' && ['join', 'live'].some(k => new URLSearchParams(window.location.search).get(k) === '1')),
    goLive: typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('live') === '1',
    errorTitle: '',
    errorText: '',
    notice: '',
    noticeTimer: null,
    mediaError: '',

    // Call
    lkState: 'disconnected', // disconnected | connecting | connected | reconnecting
    rejoinAttempts: 0,
    rejoinTimer: null,
    permissions: { audio: false, video: false, screen: false },
    media: { mic: false, cam: false, screen: false },
    mediaBusy: { mic: false, cam: false, screen: false },
    recordingBusy: false,
    // Browser recording by the host (used when the server has no Egress).
    rec: { active: false, starting: false, elapsed: '', startedAt: 0, seconds: 0, bytes: 0, uploading: false, progress: 0, error: '', downloadUrl: '', fileName: '' },
    recQuality: 'standard',
    recPresets: Object.entries(REC_PRESETS).map(([key, p]) => ({ key, label: p.label, mbPerHour: recMbPerHour(p) })),
    // Planned end of the live class (it ends for everyone then; the host can extend).
    remaining: null,
    endWarned: false,
    timeUpPolledAt: 0,
    audioBlocked: false,
    myQuality: 'unknown',
    tiles: [],
    remoteState: {}, // identity → { mic, cam, screen, speaking, quality }
    layout: 'speaker', // speaker | grid
    pinnedId: null,
    stripOpen: true, // the other cameras beside the speaker (remembered on this device)
    // My own whole-screen / window share, drawn live with this page's own spot blacked out (no mirror).
    shareSnap: { ready: false },
    // Mini window: the call floats (picture-in-picture) over other apps and tabs, so
    // on a phone I stay live while doing something else.
    // auto: open it by itself when I switch to another app or tab (remembered on this device).
    mini: { supported: false, active: false, auto: true },
    loud: false, // loud speaker (remembered on this device)
    silenced: false, // triple-tap on the speaker: all other voices off, this session only
    speakerTaps: [],
    ask: { open: false, kind: '', from: '' }, // the host asks me to turn on my mic / camera
    isFullscreen: false,
    devices: { open: false, cams: [], mics: [], speakers: [], cam: '', mic: '', speaker: '' },
    // Switch camera (front / back on a phone, the next camera on a computer). count: cameras on this
    // device (the button shows only with 2+). facing: user = front (my picture is mirrored to me),
    // environment = back (not mirrored). The choice is remembered per class on this device.
    camSwitch: { count: 0, facing: 'user', deviceId: '', busy: false },

    // Feed
    messages: [],
    lastId: 0,
    cursor: null,
    participants: [],
    counts: { participants: 0, hands: 0, questions_open: 0 },
    handBusy: false,
    // Captions: lang = the language I speak ('' = my speech is not captioned); show = I see captions.
    captions: { lang: '', show: true, open: false, error: '' },
    captionLangs: CAPTION_LANGS,
    captionLines: [], // { identity, name, text, final, at } — the latest line per speaker
    transcript: [],   // { name, text, at } — final lines received during this visit
    // Guest links (hosts only): the link, the waiting room switch and who is at the door.
    guests: cfg.guests || null,
    guestBusy: null,
    // Breakout rooms: state from the feed; currentBreakout = the SFU room I am connected to (null = main).
    breakouts: { open: false, count: 0 },
    currentBreakout: null,
    moving: false,
    breakoutBusy: null,
    // My camera background: none | blur | image (remembered on this device).
    bg: { mode: 'none', image: '', busy: false, error: '' },
    bgOpen: false,
    bgImages: (cfg.backgrounds && Array.isArray(cfg.backgrounds.images)) ? cfg.backgrounds.images : [],
    // Whiteboard (state from the feed; strokes live in `wb`).
    board: { active: false, all_can_draw: false, version: 0 },
    boardColours: PEN_COLOURS,
    boardSizes: PEN_SIZES,
    // shape: pen | highlighter | text | one of SHAPES; fill: filled shapes; smart: tidy hand-drawn lines, boxes and circles.
    boardTool: { colour: PEN_COLOURS[0], size: PEN_SIZES.medium, eraser: false, shape: 'pen', fill: false, smart: true },
    boardShapes: SHAPES,
    boardText: { open: false, value: '', x: 0, y: 0, left: 0, top: 0 },
    boardBusy: null,
    boardMine: 0, // strokes of mine on the board (enables Undo)
    // Polls / quizzes of the running session (from the feed).
    polls: [],
    pollBusy: null,
    pollDraft: { question: '', options: ['', ''], correct: null, error: '' },
    pollMaxOptions: 6,
    // Reactions floating up the stage: { id, emoji, name, left }.
    reactions: REACTIONS,
    floating: [],
    floatSeq: 0,
    lastReactionAt: 0,
    reactionSeen: {}, // identity → last time we showed one of theirs (flood guard)
    feedLoaded: false,
    feedFailures: 0,
    feedTimer: null,
    feedBusy: false,
    feedStopped: false,
    presenceTimer: null,
    online: typeof navigator === 'undefined' ? true : navigator.onLine !== false,

    // UI
    isLg: false,
    canHover: false, // mouse / trackpad (auto-hiding bars only make sense there)
    panelOpen: false,
    // Immersive mode on desktop during a call: the control bar and the side
    // panel hide and slide back in when the mouse reaches the bottom / right edge.
    chrome: { bar: true, top: true, panel: false },
    topHover: false,
    topTimer: null,
    barHover: false,
    panelHover: false,
    panelPinned: false,
    barTimer: null,
    panelTimer: null,
    tab: 'chat',
    unread: { chat: 0, qa: 0, polls: 0 },
    qaFilter: 'all',
    drafts: { chat: '', question: '' },
    replyingTo: null, // the chat message being answered
    announceMode: false,
    sending: { chat: false, question: false },
    composerError: { chat: '', question: '' },
    busy: { start: false, end: false, remove: null, message: null, mod: null, upload: false },
    copiedId: null,
    upload: { title: '', error: '' },
    confirm: { open: false, kind: '', title: '', body: '', confirmLabel: '', payload: null },
    elapsed: '',
    clockTimer: null,

    init() {
        const lg = window.matchMedia('(min-width: 1024px)');
        this.isLg = lg.matches;
        const onLg = (e) => { this.isLg = e.matches; if (e.matches) this.panelOpen = false; };
        lg.addEventListener ? lg.addEventListener('change', onLg) : lg.addListener(onLg);

        const hover = window.matchMedia('(hover: hover) and (pointer: fine)');
        this.canHover = hover.matches;
        const onHover = (e) => { this.canHover = e.matches; };
        hover.addEventListener ? hover.addEventListener('change', onHover) : hover.addListener(onHover);

        // Phone turned upright / sideways: my camera follows (9:16 ↔ 16:9).
        const upright = window.matchMedia('(orientation: portrait)');
        const onTurn = () => { if (this.media.cam) this.fitCameraShape(); };
        upright.addEventListener ? upright.addEventListener('change', onTurn) : upright.addListener(onTurn);

        this.state = this.initialState();
        // Inside a live class (or while its recording is still uploading) a staff member is not
        // signed out for being idle: components/idle-guard asks this on every tick.
        window.idleGuardHold = () => ['joining', 'in_call', 'reconnecting'].includes(this.state)
            || this.rec.active || this.rec.uploading;
        this.mini.supported = typeof HTMLVideoElement !== 'undefined'
            && ((!!document.pictureInPictureEnabled && 'requestPictureInPicture' in HTMLVideoElement.prototype)
                || 'webkitSetPresentationMode' in HTMLVideoElement.prototype);
        // Leaving the page for another app or tab during the call: the mini window opens by itself
        // (where the browser allows it without a tap; Chrome uses the media session action below).
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden' && this.mini.auto) this.openMini(true);
        });
        // Out of the call (left, ended, removed): the mini window closes too.
        this.$watch('state', (state) => {
            if (!['in_call', 'joining', 'reconnecting'].includes(state)) {
                this.closeMini(true);
                this.dropKeptScreen(); // not coming back: end a screen share kept for the reconnect
            }
        });
        // Long classes default to the small recording preset; the host's choice is remembered.
        this.recQuality = (this.room.duration_minutes || 0) > 90 ? 'small' : 'standard';
        try {
            const saved = window.localStorage.getItem('classroom.recQuality');
            if (saved && REC_PRESETS[saved]) this.recQuality = saved;
            this.loud = window.localStorage.getItem('classroom.loud') === '1';
            this.mini.auto = window.localStorage.getItem('classroom.miniAuto') !== '0';
            this.stripOpen = window.localStorage.getItem('classroom.strip') !== '0';
            const bg = JSON.parse(window.localStorage.getItem('classroom.background') || 'null');
            if (bg && bg.mode === 'blur') this.bg.mode = 'blur';
            if (bg && bg.mode === 'image' && this.bgImages.some((i) => i.url === bg.image)) Object.assign(this.bg, { mode: 'image', image: bg.image });
        } catch (e) { /* storage unavailable */ }
        this.loadCameraChoice();
        this.countCameras();
        if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) {
            navigator.mediaDevices.addEventListener('devicechange', () => this.countCameras());
        }
        this.tick();
        this.clockTimer = setInterval(() => this.tick(), 1000);

        window.addEventListener('online', () => { this.online = true; this.pollNow(); });
        window.addEventListener('offline', () => { this.online = false; });
        window.addEventListener('pagehide', () => this.onPageHide());
        // Restored from the back/forward cache: the call was torn down on pagehide.
        window.addEventListener('pageshow', (e) => {
            if (!e.persisted) return;
            if (['in_call', 'joining', 'reconnecting'].includes(this.state)) {
                this.state = this.room.status === 'live' ? 'prejoin' : 'ended';
                this.hasLeft = this.state === 'prejoin';
            }
            this.pollNow();
        });
        document.addEventListener('fullscreenchange', () => { this.isFullscreen = !!document.fullscreenElement; });
        // Do not lose a recording that is running or still uploading.
        window.addEventListener('beforeunload', (e) => {
            if (this.rec.active || this.rec.uploading) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        this.poll();
    },

    destroy() {
        delete window.idleGuardHold;
        clearInterval(this.clockTimer);
        clearTimeout(this.feedTimer);
        clearTimeout(this.rejoinTimer);
        this.stopPresence();
        this.disconnect(true);
    },

    initialState() {
        if (this.room.status === 'live') return 'prejoin';
        if (this.room.status === 'completed' || this.room.status === 'cancelled') return 'ended';

        return 'waiting';
    },

    // --- Derived --------------------------------------------------------
    get inCall() {
        return this.state === 'in_call';
    },

    get canUseMic() { return this.isManager || !!this.permissions.audio; },
    get canUseCam() { return this.isManager || !!this.permissions.video; },
    get canShare() { return this.isManager || !!this.permissions.screen; },

    get screenShareSupported() {
        return !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);
    },

    get fullscreenSupported() {
        return !!document.fullscreenEnabled;
    },

    get mediaLockedText() {
        return 'The host has not allowed participants to use this. You can still watch, chat and ask questions.';
    },

    get connection() {
        if (!this.online) return { key: 'offline', label: 'Offline' };
        if (this.state === 'reconnecting' || this.lkState === 'reconnecting') return { key: 'reconnecting', label: 'Reconnecting…' };
        if (this.state === 'joining' || this.lkState === 'connecting') return { key: 'connecting', label: 'Connecting…' };
        if (this.feedFailures >= 2 && !this.inCall) return { key: 'reconnecting', label: 'Reconnecting…' };
        if (this.inCall && this.lkState === 'connected') return { key: 'connected', label: 'Connected' };
        if (!this.feedLoaded && this.feedFailures === 0) return { key: 'connecting', label: 'Connecting…' };

        return { key: 'connected', label: this.inCall ? 'Connected' : 'Online' };
    },

    get showConnectionBanner() {
        return !this.online || this.feedFailures >= 2 || this.state === 'reconnecting';
    },

    get connectionBannerText() {
        if (!this.online) return 'You are offline. We will reconnect when your connection returns.';
        if (this.state === 'reconnecting') return 'Connection lost. Reconnecting to the class…';

        return 'Connection lost. Retrying…';
    },

    get panelVisible() {
        if (this.autoHide) return this.chrome.panel;

        return this.isLg || this.panelOpen;
    },

    /** Desktop with a mouse, in the call: bars hide until the mouse reaches the edge. */
    get autoHide() {
        return this.canHover && this.isLg && (this.state === 'in_call' || this.state === 'reconnecting');
    },

    get announcements() {
        return this.messages.filter((m) => m.type === 'announcement' && !m.is_deleted);
    },

    get chatMessages() {
        return this.messages.filter((m) => m.type === 'chat');
    },

    startReply(m) {
        this.replyingTo = m;
        this.announceMode = false;
        this.$nextTick(() => document.getElementById('chat-input')?.focus());
    },

    /** The quoted line of a reply. The loaded message wins: it may have been removed since the reply arrived. */
    quoteOf(m) {
        if (!m.reply_to) return { name: '', body: '', is_deleted: true };
        const target = this.messages.find((x) => x.id === m.reply_to.id);

        return target && target.is_deleted ? { ...m.reply_to, is_deleted: true } : m.reply_to;
    },

    showQuoted(m) {
        document.getElementById('room-msg-' + (m.reply_to && m.reply_to.id))?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    },

    /** My own chat message (shown on the right). */
    isMine(m) {
        return !!(m && m.user && Number(m.user.id) === Number(this.viewer.id));
    },

    /** Same sender within 3 minutes → one visual group (name/avatar shown once). */
    sameGroup(a, b) {
        if (!a || !b || !a.user || !b.user || Number(a.user.id) !== Number(b.user.id)) return false;
        const gap = Math.abs(Date.parse(b.created_at) - Date.parse(a.created_at));

        return Number.isNaN(gap) || gap <= 3 * 60 * 1000;
    },

    startsGroup(i) {
        const list = this.chatMessages;
        return i === 0 || !this.sameGroup(list[i - 1], list[i]);
    },

    endsGroup(i) {
        const list = this.chatMessages;
        return i === list.length - 1 || !this.sameGroup(list[i], list[i + 1]);
    },

    get questions() {
        const list = this.messages.filter((m) => m.type === 'question');
        if (this.qaFilter === 'open') return list.filter((m) => !m.is_answered && !m.is_deleted);
        if (this.qaFilter === 'answered') return list.filter((m) => m.is_answered);

        return list;
    },

    get canChat() {
        return this.room.status === 'live' && (this.isManager || !!this.room.chat_enabled) && this.state !== 'removed';
    },

    get canAsk() {
        return this.room.status === 'live' && (this.isManager || !!this.room.questions_enabled) && this.state !== 'removed';
    },

    get chatDisabledText() {
        if (this.state === 'removed') return 'You were removed from this session.';
        if (this.room.status !== 'live') return 'Chat opens when the session is live.';
        if (!this.room.chat_enabled) return 'The host has turned chat off.';

        return '';
    },

    get askDisabledText() {
        if (this.state === 'removed') return 'You were removed from this session.';
        if (this.room.status !== 'live') return 'Questions open when the session is live.';
        if (!this.room.questions_enabled) return 'The host has turned questions off.';

        return '';
    },

    get sortedParticipants() {
        return [...this.participants].sort((a, b) => {
            if (a.is_me !== b.is_me) return a.is_me ? -1 : 1;
            if ((a.role === 'host') !== (b.role === 'host')) return a.role === 'host' ? -1 : 1;
            // Raised hands next, first raised first.
            if (!!a.hand_raised_at !== !!b.hand_raised_at) return a.hand_raised_at ? -1 : 1;
            if (a.hand_raised_at && b.hand_raised_at && a.hand_raised_at !== b.hand_raised_at) {
                return a.hand_raised_at < b.hand_raised_at ? -1 : 1;
            }

            return String(a.name).localeCompare(String(b.name));
        });
    },

    get myHandRaised() {
        const me = this.participants.find((p) => p.is_me);
        return !!(me && me.hand_raised_at);
    },

    /** 1-based place in the raised-hands queue for this SFU identity, or 0. */
    handPosition(identity) {
        const queue = this.participants.filter((p) => p.hand_raised_at)
            .sort((a, b) => (a.hand_raised_at < b.hand_raised_at ? -1 : 1));
        return queue.findIndex((p) => p.identity === identity) + 1;
    },

    /** The big tile in speaker layout: pinned → screen share → active speaker → host → first. */
    get stageTile() {
        if (!this.tiles.length) return null;
        const pinned = this.pinnedId && this.tiles.find((t) => t.id === this.pinnedId);
        if (pinned) return pinned;
        const screen = this.tiles.find((t) => t.source === 'screen');
        if (screen) return screen;
        const speaking = this.tiles.find((t) => t.speaking && !t.isLocal && t.source === 'camera');
        if (speaking) return speaking;
        const host = this.tiles.find((t) => t.isHost && !t.isLocal && t.source === 'camera');
        if (host) return host;

        return this.tiles.find((t) => !t.isLocal) || this.tiles[0];
    },

    /** Camera in the corner of the whiteboard: whoever speaks, else the host. */
    get boardPipTile() {
        const cams = this.tiles.filter((t) => t.source === 'camera' && !t.isLocal && t.hasVideo);
        return cams.find((t) => t.speaking) || cams.find((t) => t.isHost) || null;
    },

    get filmstripTiles() {
        const main = this.stageTile;
        return this.tiles.filter((t) => !main || t.id !== main.id);
    },

    get gridClass() {
        const n = this.tiles.length;
        if (n <= 1) return 'grid-cols-1';
        if (n === 2) return 'grid-cols-1 sm:grid-cols-2';
        if (n <= 4) return 'grid-cols-2';
        if (n <= 9) return 'grid-cols-2 md:grid-cols-3';

        return 'grid-cols-3 md:grid-cols-4';
    },

    // --- Clock ----------------------------------------------------------
    tick() {
        // Captions fade a few seconds after the speaker stops.
        if (this.captionLines.length) {
            const now = Date.now();
            const keep = this.captionLines.filter((l) => now - l.at < CAPTION_SHOW_MS);
            if (keep.length !== this.captionLines.length) this.captionLines = keep;
        }
        if (this.rec.active && this.rec.startedAt) {
            this.rec.elapsed = this.clock(Math.floor((Date.now() - this.rec.startedAt) / 1000));
        }

        // Time left before the class ends for everyone.
        const endsAt = this.room.status === 'live' && this.room.ends_at ? Date.parse(this.room.ends_at) : NaN;
        if (Number.isNaN(endsAt)) {
            this.remaining = null;
        } else {
            this.remaining = Math.floor((endsAt - Date.now()) / 1000);
            if (this.remaining <= 300 && this.remaining > 0 && !this.endWarned) {
                this.endWarned = true;
                this.flash(this.isManager
                    ? 'The class ends in 5 minutes. Use “+15 min” in the top bar if you need more time.'
                    : 'The class ends in 5 minutes.', 9000);
            }
            if (this.remaining > 300) this.endWarned = false; // extended
            // Time is up: the server ends it on the next poll — ask now (at most every 5 s).
            if (this.remaining <= 0 && Date.now() - this.timeUpPolledAt > 5000) {
                this.timeUpPolledAt = Date.now();
                this.pollNow();
            }
        }

        if (this.room.status !== 'live' || !this.room.started_at) {
            this.elapsed = '';
            return;
        }
        const start = Date.parse(this.room.started_at);
        if (Number.isNaN(start)) {
            this.elapsed = '';
            return;
        }
        const total = Math.max(0, Math.floor((Date.now() - start) / 1000));
        const h = Math.floor(total / 3600);
        const m = Math.floor((total % 3600) / 60);
        const s = total % 60;
        const pad = (n) => String(n).padStart(2, '0');
        this.elapsed = (h > 0 ? h + ':' + pad(m) : pad(m)) + ':' + pad(s);
    },

    clock(total) {
        const h = Math.floor(total / 3600);
        const m = Math.floor((total % 3600) / 60);
        const s = total % 60;
        const pad = (n) => String(n).padStart(2, '0');

        return (h > 0 ? h + ':' + pad(m) : pad(m)) + ':' + pad(s);
    },

    formatTime(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        if (Number.isNaN(d.getTime())) return '';

        return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    },

    formatBytes,
    linkify,

    flash(text, ms = 5000) {
        this.notice = text;
        clearTimeout(this.noticeTimer);
        this.noticeTimer = setTimeout(() => { this.notice = ''; }, ms);
    },

    // --- Feed polling ----------------------------------------------------
    pollNow() {
        clearTimeout(this.feedTimer);
        this.poll();
    },

    async poll() {
        if (this.feedBusy) return;
        this.feedBusy = true;
        let delay = this.cfg.pollMs || 4000;

        try {
            const params = new URLSearchParams();
            if (this.lastId > 0) params.set('after', String(this.lastId));
            if (this.cursor && this.lastId > 0) params.set('since', this.cursor);
            const url = this.urls.feed + (params.toString() ? '?' + params.toString() : '');

            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });

            if (response.status === 401 || response.status === 419) {
                this.feedStopped = true;
                this.disconnect(true);
                this.fail('Your session expired', 'Reload the page and sign in again to continue.');
                return;
            }
            if (response.status === 403 || response.status === 404) {
                this.feedStopped = true;
                this.disconnect(true);
                this.fail('This class is no longer available', 'You no longer have access to this class.');
                return;
            }
            if (!response.ok) throw new Error('feed ' + response.status);

            const data = await response.json();
            this.applyFeed(data);
            this.feedFailures = 0;
        } catch (e) {
            this.feedFailures += 1;
            delay = Math.min(MAX_BACKOFF_MS, (this.cfg.pollMs || 4000) * Math.pow(2, this.feedFailures));
        } finally {
            this.feedBusy = false;
            if (!this.feedStopped) {
                clearTimeout(this.feedTimer);
                this.feedTimer = setTimeout(() => this.poll(), document.hidden ? Math.max(delay, 15000) : delay);
            }
        }
    },

    applyFeed(data) {
        if (!data || typeof data !== 'object') return;
        const firstLoad = !this.feedLoaded;

        if (data.cursor) this.cursor = data.cursor;

        if (data.room) {
            const wasLive = this.room.status === 'live';
            Object.assign(this.room, data.room);
            if (data.room.status === 'live' && !wasLive) this.tick();
        }

        (data.messages || []).forEach((m) => this.upsertMessage(m, !firstLoad));
        (data.updates || []).forEach((m) => this.upsertMessage(m, false));

        if (Array.isArray(data.participants)) {
            // Tell the host when someone new raises a hand (not on the first load).
            if (this.isManager && !firstLoad) {
                const before = new Set(this.participants.filter((p) => p.hand_raised_at).map((p) => p.user_id));
                const raised = data.participants.filter((p) => p.hand_raised_at && !p.is_me && !before.has(p.user_id));
                if (raised.length === 1) this.flash('✋ ' + raised[0].name + ' raised their hand');
                else if (raised.length > 1) this.flash('✋ ' + raised.length + ' people raised their hand');
            }
            this.participants = data.participants;
        }
        if (data.counts) this.counts = data.counts;
        if (Array.isArray(data.materials)) this.materials = data.materials;
        if (Array.isArray(data.polls)) this.applyPolls(data.polls, firstLoad);
        if (data.board) this.applyBoard(data.board);
        if (data.guests && this.isManager) {
            // Tell the host when someone new is waiting to be let in.
            if (!firstLoad && this.guests) {
                const before = new Set((this.guests.waiting || []).map((g) => g.user_id));
                const fresh = (data.guests.waiting || []).filter((g) => !before.has(g.user_id));
                if (fresh.length === 1) this.flash('🚪 ' + fresh[0].name + ' is waiting to join', 7000);
                else if (fresh.length > 1) this.flash('🚪 ' + fresh.length + ' people are waiting to join', 7000);
            }
            this.guests = data.guests;
        }
        if (data.breakouts) this.breakouts = { open: !!data.breakouts.open, count: data.breakouts.count | 0 };
        // Laravel says which room I belong in; follow it (rooms opened, closed, or I was moved).
        if (data.me && this.inCall && !this.moving) {
            const target = Number.isInteger(data.me.breakout) ? data.me.breakout : null;
            if (target !== this.currentBreakout) this.moveToRoom(target);
        }
        if (data.me && data.me.permissions) this.applyPermissions(data.me.permissions);
        this.feedLoaded = true;

        if (data.me && data.me.removed && this.state !== 'removed') {
            this.enterRemoved();
            return;
        }

        this.syncState();

        if (firstLoad) this.$nextTick(() => this.scrollToBottom(true));
    },

    /** Move the page between screens as the room status changes. */
    syncState() {
        const status = this.room.status;

        if (status === 'live') {
            if (this.state === 'waiting' || (this.state === 'ended' && !lk.room)) {
                this.hasLeft = false;
                this.state = 'prejoin';
            }
            if (this.autoJoin && this.state === 'prejoin' && !this.hasLeft) {
                this.autoJoin = false; // once: after leaving, rejoining is their choice
                this.join();
            }
            return;
        }

        if (['prejoin', 'joining', 'in_call', 'reconnecting'].includes(this.state)) {
            this.disconnect(true);
            this.state = 'ended';
        } else if (this.state === 'waiting' && (status === 'completed' || status === 'cancelled')) {
            this.state = 'ended';
        } else if (this.state === 'ended' && (status === 'scheduled' || status === 'draft')) {
            this.state = 'waiting';
        }
    },

    upsertMessage(m, countUnread) {
        if (!m || !m.id) return;
        const index = this.messages.findIndex((x) => x.id === m.id);

        if (index >= 0) {
            this.messages.splice(index, 1, m);
            return;
        }

        const nearBottom = this.isNearBottom();
        let pos = this.messages.length;
        while (pos > 0 && this.messages[pos - 1].id > m.id) pos -= 1;
        this.messages.splice(pos, 0, m);
        if (m.id > this.lastId) this.lastId = m.id;

        const mine = m.user && Number(m.user.id) === Number(this.viewer.id);
        if (countUnread && !mine) {
            const bucket = m.type === 'question' ? 'qa' : 'chat';
            if (!this.panelVisible || this.tab !== bucket) this.unread[bucket] += 1;
            if (m.type === 'announcement') this.flash('Announcement from the host: ' + m.body, 8000);
        }

        if (nearBottom || mine) this.$nextTick(() => this.scrollToBottom());
    },

    isNearBottom() {
        const list = this.tab === 'qa' ? this.$refs.qaList : this.$refs.chatList;
        if (!list) return true;

        return list.scrollHeight - list.scrollTop - list.clientHeight < 80;
    },

    scrollToBottom(force = false) {
        ['chatList', 'qaList'].forEach((ref) => {
            const el = this.$refs[ref];
            if (el && (force || el.offsetParent !== null)) el.scrollTop = el.scrollHeight;
        });
    },

    // --- Panel -------------------------------------------------------------
    openTab(name) {
        this.tab = name;
        if (this.autoHide) {
            // Opened on purpose (button / keyboard): stays until closed.
            this.chrome.panel = true;
            this.panelPinned = true;
        } else if (!this.isLg) {
            this.panelOpen = true;
        }
        if (name === 'chat') this.unread.chat = 0;
        if (name === 'qa') this.unread.qa = 0;
        if (name === 'polls') this.unread.polls = 0;
        this.$nextTick(() => {
            this.scrollToBottom(true);
            if (name === 'cameras') this.attachVideos();
        });
    },

    /** Everyone with a camera tile, for the Cameras tab (the stage shows only the speaker). */
    get cameraTiles() {
        return this.tiles.filter((t) => t.source === 'camera');
    },

    togglePanel(name) {
        if (this.autoHide && this.chrome.panel && this.tab === name) {
            this.closePanel();
            return;
        }
        if (!this.autoHide && !this.isLg && this.panelOpen && this.tab === name) {
            this.panelOpen = false;
            return;
        }
        this.openTab(name);
    },

    closePanel() {
        this.panelOpen = false;
        this.chrome.panel = false;
        this.panelPinned = false;
    },

    // --- Auto-hiding control bar & side panel (desktop, in the call) ------------
    onPointerMove(e) {
        if (!this.autoHide) return;
        if (e.clientY >= window.innerHeight - 110) this.showBar();
        else this.scheduleBarHide();
        // The top bar (title, timer, End session) comes back when the mouse reaches the very top
        // edge (a thin strip, so the whiteboard tools just below stay usable).
        if (e.clientY <= 10) this.showTop();
        else this.scheduleTopHide();
        if (e.clientX >= window.innerWidth - 28) this.showPanel();
    },

    showBar() {
        clearTimeout(this.barTimer);
        this.barTimer = null;
        this.chrome.bar = true;
    },

    scheduleBarHide(delay = 2000) {
        if (!this.autoHide || this.barHover || this.barTimer) return;
        this.barTimer = setTimeout(() => {
            this.barTimer = null;
            // Keep it while the mouse is on it or a control inside it has keyboard focus.
            const focusInside = this.$refs.controlBar && this.$refs.controlBar.contains(document.activeElement);
            if (this.autoHide && !this.barHover && !focusInside) this.chrome.bar = false;
        }, delay);
    },

    showPanel() {
        clearTimeout(this.panelTimer);
        this.chrome.panel = true;
    },

    onPanelLeave() {
        this.panelHover = false;
        if (!this.autoHide || this.panelPinned) return;
        clearTimeout(this.panelTimer);
        this.panelTimer = setTimeout(() => {
            const typing = this.$refs.panel && this.$refs.panel.contains(document.activeElement)
                && ['TEXTAREA', 'INPUT', 'SELECT'].includes(document.activeElement.tagName);
            if (!this.panelHover && !this.panelPinned && !typing && !this.confirm.open) this.chrome.panel = false;
        }, 600);
    },

    /** Show both bars briefly (entering the call), then let them tuck away. */
    revealChrome() {
        this.showBar();
        this.showTop();
        this.$nextTick(() => {
            this.scheduleBarHide(3500);
            this.scheduleTopHide(3500);
        });
    },

    showTop() {
        clearTimeout(this.topTimer);
        this.topTimer = null;
        this.chrome.top = true;
    },

    scheduleTopHide(delay = 2000) {
        if (!this.autoHide || this.topHover || this.topTimer) return;
        this.topTimer = setTimeout(() => {
            this.topTimer = null;
            // Keep it while the mouse is on it or one of its buttons has keyboard focus.
            const focusInside = this.$refs.topBar && this.$refs.topBar.contains(document.activeElement);
            if (this.autoHide && !this.topHover && !focusInside) this.chrome.top = false;
        }, delay);
    },

    // --- Joining -----------------------------------------------------------
    /** Ask Laravel for a short-lived token (join and reconnect use the same checks). */
    async requestToken(url, body = {}) {
        let response;
        let data;
        try {
            response = await fetch(url, {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(body),
            });
            data = await readJson(response);
        } catch (e) {
            return { ok: false, network: true };
        }

        return { ok: response.ok, status: response.status, data };
    },

    async join() {
        if (['joining', 'in_call', 'reconnecting'].includes(this.state)) return;
        this.state = 'joining';
        this.hasLeft = false;
        this.mediaError = '';
        this.rejoinAttempts = 0;

        const result = await this.requestToken(this.urls.join);
        if (!(await this.handleTokenResult(result))) return;

        // Everyone (hosts, guests, ?live=1 arrivals) joins with camera and microphone OFF;
        // they switch them on themselves with the mic / camera controls.
        await this.connect(result.data.config, false);
    },

    /** Maps token errors to screens. Returns true when a config is available. */
    async handleTokenResult(result) {
        if (result.network) {
            this.fail('Could not reach the classroom', 'Check your internet connection and try again.');
            return false;
        }
        if (result.ok && result.data && result.data.config) return true;

        const data = result.data;
        const reason = data && data.reason;
        if (reason === 'removed') { this.enterRemoved(); return false; }
        if (reason === 'not_live') {
            this.flash(errorMessage(data, 'This live session is not running right now.'));
            this.state = ['completed', 'cancelled'].includes(this.room.status) ? 'ended' : 'waiting';
            this.pollNow();
            return false;
        }
        if (reason === 'locked') {
            this.state = 'prejoin';
            this.flash(errorMessage(data, 'The host has locked this class.'), 8000);
            return false;
        }
        if (result.status === 419) { this.fail('Your session expired', 'Reload the page and try again.'); return false; }
        if (result.status === 429) { this.fail('Too many attempts', 'Please wait a minute before trying again.'); return false; }
        if (reason === 'provider_unavailable') {
            this.fail('Live video is unavailable', errorMessage(data, 'The live video server is not available.'));
            return false;
        }

        this.fail('You cannot join this session', errorMessage(data, 'Something went wrong. Please try again.'));
        return false;
    },

    /** Open the WebRTC connection to our SFU with a config from Laravel. */
    async connect(config, publishOnJoin) {
        let mod;
        try {
            mod = await loadLiveKit();
        } catch (e) {
            this.sendLeave(false);
            this.fail('The classroom could not load', 'Part of the page failed to download. Check your connection and try again.');
            return;
        }
        lk.mod = mod;

        if (!mod.isBrowserSupported()) {
            this.sendLeave(false);
            this.fail('This browser cannot join live classes',
                'Use a recent version of Chrome, Edge, Firefox or Safari (on iPhone/iPad use Safari 14.5 or newer).');
            return;
        }

        this.applyPermissions(config.permissions || {});
        this.disconnect(true);

        // Cameras that keep moving on weak connections: HD for good connections plus
        // smaller copies, so a slow phone network gets a smaller picture instead of a
        // frozen one. Computers send 1080p (+ 720p and 360p copies); phones send 720p
        // (+ 360p and 180p) — less to upload and to encode on a weak phone. Under
        // congestion a camera lowers its quality a little before dropping frames.
        // A phone held upright films upright (9:16), see cameraResolution().
        const phone = !this.canHover;
        const room = new mod.Room({
            // Picks the copy that fits each viewer's screen and connection, and pauses
            // cameras nobody has on screen (so many cameras do not make everyone download all of them).
            adaptiveStream: true,
            dynacast: true,
            disconnectOnPageLeave: false, // pagehide is handled below (leave beacon first)
            // A network drop must not end my screen share: the browser only lets a share start
            // from a click, so a stopped one could not come back by itself after the reconnect.
            // Tracks survive the drop; onDisconnected stops the ones we do not keep, and a share
            // I stop (or the host stops) while connected is stopped in LocalTrackUnpublished.
            stopLocalTrackOnUnpublish: false,
            videoCaptureDefaults: { resolution: this.cameraResolution(mod) },
            audioCaptureDefaults: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
            publishDefaults: {
                simulcast: true,
                videoEncoding: { maxBitrate: phone ? 1700000 : 3000000, maxFramerate: 30, priority: 'high' },
                videoSimulcastLayers: phone ? [mod.VideoPresets.h180, mod.VideoPresets.h360] : [mod.VideoPresets.h360, mod.VideoPresets.h720],
                degradationPreference: 'balanced',
                // Slides and code: sharp 1080p text at up to 4 Mbps, with a 720p copy for weak connections.
                screenShareEncoding: { maxBitrate: 4000000, maxFramerate: 15, priority: 'high' },
                screenShareSimulcastLayers: [mod.ScreenSharePresets.h720fps15],
                dtx: true,
            },
        });
        lk.room = room;
        lk.intentional = false;
        this.wireRoom(room, mod);

        this.lkState = 'connecting';
        const rtcConfig = { iceTransportPolicy: config.ice_transport_policy === 'relay' ? 'relay' : 'all' };
        if (Array.isArray(config.ice_servers) && config.ice_servers.length) rtcConfig.iceServers = config.ice_servers;

        let timer;
        try {
            // Never spin forever: an unreachable server fails after CONNECT_TIMEOUT_MS.
            const timeout = new Promise((resolve, reject) => {
                timer = setTimeout(() => reject(new Error('timeout')), CONNECT_TIMEOUT_MS);
            });
            await Promise.race([room.connect(config.server_url, config.token, { autoSubscribe: true, rtcConfig }), timeout]);
        } catch (e) {
            if (lk.room !== room) return; // replaced meanwhile
            this.disconnect(true);
            this.sendLeave(false);
            const timedOut = e && e.message === 'timeout';
            this.fail('Could not connect to the live classroom',
                (timedOut ? 'The video server (' + config.server_url + ') did not answer within ' + (CONNECT_TIMEOUT_MS / 1000) + ' seconds. '
                    : 'The video server did not answer. ')
                + 'Check your connection; on a work or school network video calls may be blocked. Try another network, then Retry.');
            return;
        } finally {
            clearTimeout(timer);
        }
        if (lk.room !== room) return;

        this.lkState = 'connected';
        this.state = 'in_call';
        this.rejoinAttempts = 0;
        this.currentBreakout = Number.isInteger(config.breakout) ? config.breakout : null;
        this.revealChrome();
        this.startPresence();
        this.pollNow();
        this.refreshTiles();

        if (!room.canPlaybackAudio) this.audioBlocked = true;
        this.setupMediaSession();
        this.miniTip();
        if (this.loud) this.applyLoud();

        if (publishOnJoin) {
            if (this.canUseMic) await this.setMic(true, true);
            if (this.canUseCam) await this.setCam(true, true);
        }
    },

    wireRoom(room, mod) {
        const E = mod.RoomEvent;
        const refresh = () => this.scheduleRefresh();

        room
            .on(E.ParticipantConnected, refresh)
            .on(E.ParticipantDisconnected, (p) => {
                if (this.pinnedId && this.pinnedId.startsWith(p.identity + ':')) this.pinnedId = null;
                refresh();
            })
            .on(E.TrackSubscribed, (track) => {
                if (track.kind === 'audio') {
                    const el = track.attach();
                    el.dataset.lkAudio = '1';
                    this.$refs.audioSink && this.$refs.audioSink.appendChild(el);
                    if (this.loud) this.applyLoud();
                    if (this.silenced) this.applySilence();
                    this.recAttachAudio(); // their voice goes into a recording in progress
                }
                refresh();
            })
            .on(E.TrackUnsubscribed, (track) => {
                track.detach().forEach((el) => { if (el.dataset && el.dataset.lkAudio) el.remove(); });
                if (track.kind === 'audio' && this.loud) this.applyLoud();
                refresh();
            })
            .on(E.TrackSubscriptionFailed, () => this.flash('A participant’s video could not be received. It will retry automatically.'))
            .on(E.TrackMuted, refresh)
            .on(E.TrackUnmuted, () => { this.recAttachAudio(); refresh(); })
            .on(E.LocalTrackPublished, (pub) => {
                if (pub && pub.track) lk.localTracks.add(pub.track);
                this.recAttachAudio();
                if (pub && pub.source === mod.Track.Source.Camera && this.bg.mode !== 'none') this.applyBackground();
                refresh();
            })
            .on(E.LocalTrackUnpublished, (pub) => {
                // Unpublished while still connected (I pressed Stop sharing, or the host took the right
                // away): end the capture too. After a network drop the room is no longer connected and
                // onDisconnected decides instead.
                const track = pub && pub.track;
                const S = mod.Track.Source;
                if (track && (track.source === S.ScreenShare || track.source === S.ScreenShareAudio)) {
                    setTimeout(() => {
                        if (lk.room === room && room.state === mod.ConnectionState.Connected && !lk.keptScreen.includes(track)) {
                            lk.localTracks.delete(track);
                            track.stop();
                        }
                    }, 0);
                }
                refresh();
            })
            .on(E.ActiveSpeakersChanged, refresh)
            .on(E.ConnectionQualityChanged, refresh)
            .on(E.ParticipantPermissionsChanged, (prev, participant) => {
                if (participant && participant.isLocal) this.onLocalPermissionsChanged(participant);
            })
            .on(E.AudioPlaybackStatusChanged, () => { this.audioBlocked = !room.canPlaybackAudio; })
            .on(E.MediaDevicesError, (e) => { this.mediaError = this.deviceHelp('camera', e); })
            .on(E.MediaDevicesChanged, () => this.onDevicesChanged())
            .on(E.DataReceived, (payload, participant, kind, topic) => this.onData(payload, topic, participant))
            .on(E.Reconnecting, () => { this.lkState = 'reconnecting'; })
            .on(E.SignalReconnecting, () => { this.lkState = 'reconnecting'; })
            .on(E.Reconnected, () => { this.lkState = 'connected'; this.pollNow(); refresh(); })
            .on(E.Disconnected, (reason) => this.onDisconnected(room, reason));
    },

    /** Coalesce bursts of SFU events into one re-render per frame. */
    scheduleRefresh() {
        if (lk.refreshFrame) return;
        lk.refreshFrame = requestAnimationFrame(() => {
            lk.refreshFrame = null;
            this.refreshTiles();
        });
    },

    /** Rebuild the plain tile list from the SFU room state, then attach video elements. */
    refreshTiles() {
        const room = lk.room;
        const mod = lk.mod;
        if (!room || !mod) {
            this.tiles = [];
            return;
        }

        const S = mod.Track.Source;
        const people = [room.localParticipant, ...room.remoteParticipants.values()];
        const tiles = [];
        const remoteState = {};

        people.forEach((p) => {
            let meta = {};
            try { meta = p.metadata ? JSON.parse(p.metadata) : {}; } catch (e) { meta = {}; }
            const camPub = p.getTrackPublication(S.Camera);
            const micPub = p.getTrackPublication(S.Microphone);
            const screenPub = p.getTrackPublication(S.ScreenShare);
            const cam = !!(camPub && !camPub.isMuted && camPub.track);
            const mic = !!(micPub && !micPub.isMuted);
            const screen = !!(screenPub && !screenPub.isMuted && screenPub.track);
            const base = {
                identity: p.identity,
                name: p.name || p.identity,
                isLocal: !!p.isLocal,
                isHost: meta.role === 'host',
                mic,
                speaking: !!p.isSpeaking,
                quality: String(p.connectionQuality || 'unknown'),
            };

            remoteState[p.identity] = { mic, cam, screen, speaking: base.speaking, quality: base.quality };
            tiles.push({ ...base, id: p.identity + ':camera', source: 'camera', hasVideo: cam });
            // My own screen share is shown to me too (what everyone sees) when it cannot mirror itself.
            if (screen) {
                tiles.push({ ...base, id: p.identity + ':screen', source: 'screen', hasVideo: !p.isLocal || this.ownSharePreview(screenPub), selfShare: !!p.isLocal });
            }
        });

        const local = room.localParticipant;
        this.media.mic = !!local.isMicrophoneEnabled;
        this.$nextTick(() => this.syncCaptions());
        this.media.cam = !!local.isCameraEnabled;
        this.media.screen = !!local.isScreenShareEnabled;
        this.syncShareSnap(local.getTrackPublication(S.ScreenShare));
        this.syncMediaSession();
        this.myQuality = String(local.connectionQuality || 'unknown');
        if (this.pinnedId && !tiles.some((t) => t.id === this.pinnedId)) this.pinnedId = null;

        // Someone started sharing (or I joined while they share): it goes big for everyone.
        const shownScreens = new Set(this.tiles.filter((t) => t.source === 'screen').map((t) => t.id));
        const newShare = tiles.find((t) => t.source === 'screen' && !t.isLocal && !shownScreens.has(t.id));

        this.remoteState = remoteState;
        this.tiles = tiles;
        if (newShare) this.bringToFront();
        this.$nextTick(() => this.attachVideos());
    },

    /** Attach each tile's video track to its <video data-tile-id>. */
    attachVideos() {
        const room = lk.room;
        const mod = lk.mod;
        if (!room || !mod) return;
        const S = mod.Track.Source;

        this.$root.querySelectorAll('video[data-tile-id]').forEach((el) => {
            const [identity, source] = String(el.dataset.tileId).split(':');
            const isMe = identity === room.localParticipant.identity;
            const p = isMe ? room.localParticipant : room.remoteParticipants.get(identity);
            const pub = p && p.getTrackPublication(source === 'screen' ? S.ScreenShare : S.Camera);
            // My own screen share only while its preview is on (see refreshTiles).
            const track = pub && !pub.isMuted && !(isMe && source === 'screen' && !this.ownSharePreview(pub)) ? pub.track : null;

            if (!track) {
                if (el.srcObject) el.srcObject = null;
                el._lkTrack = null;
                return;
            }
            if (el._lkTrack !== track) {
                if (el._lkTrack) el._lkTrack.detach(el);
                track.attach(el);
                el._lkTrack = track;
            }
            if (source !== 'screen') this.watchVideoShape(el);
        });
        this.syncMini();
    },

    /**
     * Cameras fill their tile, except when the picture and the tile are turned
     * different ways (an upright 9:16 phone camera in a wide tile, or a wide
     * camera on an upright phone screen): then the whole picture shows, with
     * bars at the sides, instead of a thin cropped strip.
     */
    watchVideoShape(el) {
        if (el._lkShape) { el._lkShape(); return; }
        const fit = () => {
            const vw = el.videoWidth, vh = el.videoHeight, bw = el.clientWidth, bh = el.clientHeight;
            const mismatch = vw && vh && bw && bh && (vh > vw) !== (bh > bw);
            el.style.objectFit = mismatch ? 'contain' : '';
        };
        el._lkShape = fit;
        el.addEventListener('loadedmetadata', fit);
        el.addEventListener('resize', fit); // the picture changed size (a phone was turned)
        if (typeof ResizeObserver !== 'undefined') {
            if (!lk.shapeObserver) lk.shapeObserver = new ResizeObserver((entries) => entries.forEach((en) => en.target._lkShape && en.target._lkShape()));
            lk.shapeObserver.observe(el);
        }
        fit();
    },

    tileState(identity) {
        return this.remoteState[identity] || null;
    },

    qualityLabel(q) {
        return { excellent: 'Excellent connection', good: 'Good connection', poor: 'Poor connection', lost: 'Connection lost' }[q] || 'Measuring connection…';
    },

    qualityBars(q) {
        return { excellent: 3, good: 2, poor: 1, lost: 0 }[q] ?? 0;
    },

    /**
     * Something everyone must see (a screen share that just started, the
     * whiteboard): the stage shows it big — speaker view, no pin — and on a
     * phone the side panel that covers the stage closes.
     */
    bringToFront() {
        this.layout = 'speaker';
        this.pinnedId = null;
        if (!this.isLg) this.panelOpen = false;
        // Desktop call: the side panel slides away too (it comes back at the right edge).
        if (this.autoHide) {
            this.chrome.panel = false;
            this.panelPinned = false;
        }
        this.$nextTick(() => this.attachVideos());
    },

    // --- Loud speaker -----------------------------------------------------------
    /**
     * Everyone else's voices made louder (for quiet phones and laptops): their audio
     * goes through a gain and a limiter (so it does not crackle) instead of playing
     * from the <audio> elements, which stay attached but muted. Off = the normal path.
     */
    /**
     * The speaker button: one tap = loud speaker on/off; three quick taps = silence
     * everyone else on this device (and again to bring the sound back). The first two
     * taps flip the loud speaker twice, so it ends exactly as it was.
     */
    speakerTap() {
        const now = Date.now();
        this.speakerTaps = (this.speakerTaps || []).filter((t) => now - t < 900);
        this.speakerTaps.push(now);
        if (this.speakerTaps.length >= 3) {
            this.speakerTaps = [];
            this.toggleSilence();
            return;
        }
        this.toggleLoud();
    },

    /** Silence (or restore) every other voice, for this device only. */
    toggleSilence() {
        this.silenced = !this.silenced;
        this.applySilence();
        this.flash(this.silenced ? 'Class sound is off on this device. Tap the speaker 3 times to hear again.' : 'Class sound is back on.', this.silenced ? 6000 : undefined);
    },

    applySilence() {
        const sink = this.$refs.audioSink;
        // Loud speaker keeps the elements muted (it plays through its own gain).
        if (sink) sink.querySelectorAll('audio').forEach((el) => { el.muted = this.silenced || !!lk.loud; });
        if (lk.loud) lk.loud.gain.gain.value = this.silenced ? 0 : LOUD_GAIN;
    },

    toggleLoud() {
        this.loud = !this.loud;
        try { window.localStorage.setItem('classroom.loud', this.loud ? '1' : '0'); } catch (e) { /* storage unavailable */ }
        this.applyLoud();
        this.flash(this.loud ? '🔊 Loud speaker on. Everyone sounds louder.' : 'Loud speaker off.');
    },

    applyLoud() {
        const room = lk.room;
        const sink = this.$refs.audioSink;
        if (!this.loud || !room) {
            this.stopLoud();
            return;
        }
        if (!lk.loud) {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) {
                this.loud = false;
                this.flash('This browser cannot make the sound louder. Turn up the volume of your device.', 7000);
                return;
            }
            const ctx = new Ctx();
            const gain = ctx.createGain();
            gain.gain.value = this.silenced ? 0 : LOUD_GAIN;
            const limiter = ctx.createDynamicsCompressor();
            limiter.threshold.value = -12;
            limiter.knee.value = 6;
            limiter.ratio.value = 12;
            limiter.attack.value = 0.003;
            limiter.release.value = 0.25;
            gain.connect(limiter);
            limiter.connect(ctx.destination);
            lk.loud = { ctx, gain, sources: new Map() };
            if (this.devices.speaker && typeof ctx.setSinkId === 'function') ctx.setSinkId(this.devices.speaker).catch(() => {});
        }
        const boost = lk.loud;
        if (boost.ctx.state !== 'running') boost.ctx.resume().catch(() => {});

        const live = new Set();
        room.remoteParticipants.forEach((p) => {
            p.audioTrackPublications.forEach((pub) => {
                const mst = pub.track && pub.track.mediaStreamTrack;
                if (!mst || mst.readyState === 'ended') return;
                live.add(mst);
                if (boost.sources.has(mst)) return;
                try {
                    const source = boost.ctx.createMediaStreamSource(new MediaStream([mst]));
                    source.connect(boost.gain);
                    boost.sources.set(mst, source);
                } catch (e) { /* this track plays normally */ }
            });
        });
        boost.sources.forEach((source, mst) => {
            if (live.has(mst)) return;
            source.disconnect();
            boost.sources.delete(mst);
        });
        // The elements keep the streams flowing (Chrome needs that) but no longer play them.
        if (sink) sink.querySelectorAll('audio').forEach((el) => { el.muted = true; });
    },

    stopLoud() {
        const boost = lk.loud;
        lk.loud = null;
        if (boost) {
            boost.sources.forEach((source) => source.disconnect());
            boost.ctx.close().catch(() => {});
        }
        const sink = this.$refs.audioSink;
        if (sink) sink.querySelectorAll('audio').forEach((el) => { el.muted = this.silenced; });
    },

    // --- Asking someone to unmute ------------------------------------------------
    /**
     * Nobody can switch on another person's microphone or camera (browsers and the
     * SFU do not allow it, and Zoom asks too): the host asks, they tap to accept.
     * Rights the person lacks are granted first, so the request can be accepted.
     */
    async askToTurnOn(p, kind) {
        const room = lk.room;
        if (!this.isManager || !room || this.lkState !== 'connected' || !p || !p.identity) return;
        const right = kind === 'video' ? 'video' : 'audio';
        if (p.permissions && !p.permissions[right]) {
            const ok = await this.setParticipantRight(p, right, true);
            if (!ok) return;
        }
        try {
            const bytes = new TextEncoder().encode(JSON.stringify({ t: 'ask', k: right }));
            await room.localParticipant.publishData(bytes, { reliable: true, topic: DATA_TOPIC, destinationIdentities: [p.identity] });
            this.flash('Asked ' + p.name + ' to turn on their ' + (right === 'video' ? 'camera' : 'microphone') + '.');
        } catch (e) {
            this.flash('Could not reach ' + p.name + '. Try again.', 7000);
        }
    },

    /** A request from the host (checked: the sender's role comes from their signed token). */
    onAskToTurnOn(kind, participant) {
        let meta = {};
        try { meta = participant && participant.metadata ? JSON.parse(participant.metadata) : {}; } catch (e) { meta = {}; }
        if (meta.role !== 'host' || !['audio', 'video'].includes(kind)) return;
        if (kind === 'audio' ? this.media.mic : this.media.cam) return;
        this.ask = { open: true, kind, from: participant.name || 'The host' };
    },

    async acceptAsk() {
        const kind = this.ask.kind;
        this.ask = { open: false, kind: '', from: '' };
        // The host may have just given me the right: make sure this page knows before trying.
        if (!(kind === 'video' ? this.canUseCam : this.canUseMic)) await this.poll();
        if (kind === 'video') await this.setCam(true);
        else await this.setMic(true);
    },

    declineAsk() {
        this.ask = { open: false, kind: '', from: '' };
    },

    // --- Mini window (picture-in-picture) ------------------------------------
    /** What the mini window shows: the main video, else someone else's video, else my camera. */
    get miniTile() {
        const main = this.stageTile;
        if (main && main.hasVideo && !main.selfShare) return main;
        const remote = this.tiles.filter((t) => !t.isLocal && t.hasVideo);

        return remote.find((t) => t.source === 'screen') || remote.find((t) => t.speaking) || remote.find((t) => t.isHost)
            || remote[0] || this.tiles.find((t) => t.isLocal && t.source === 'camera' && t.hasVideo) || null;
    },

    /** Keep the (hidden) mini window video on the right track, so it can open at once. */
    syncMini() {
        const room = lk.room;
        const mod = lk.mod;
        const t = this.miniTile;
        let track = null;
        if (room && mod && t) {
            const p = t.isLocal ? room.localParticipant : room.remoteParticipants.get(t.identity);
            const pub = p && p.getTrackPublication(t.source === 'screen' ? mod.Track.Source.ScreenShare : mod.Track.Source.Camera);
            track = pub && !pub.isMuted ? pub.track || null : null;
        }
        this.setMiniSource(track);
    },

    /** null = a still card with the class title (nobody has video, or between rooms). */
    setMiniSource(track) {
        const el = this.$refs.pipVideo;
        if (!el) return;
        if (track) {
            if (el._lkTrack === track) return;
            if (el._lkTrack) el._lkTrack.detach(el);
            track.attach(el);
            el._lkTrack = track;
            return;
        }
        if (el._lkTrack) el._lkTrack.detach(el);
        el._lkTrack = null;
        const stream = this.miniPlaceholder();
        if (stream && el.srcObject !== stream) {
            el.srcObject = stream;
            this.drawMiniPlaceholder();
        }
    },

    miniPlaceholder() {
        if (lk.miniCard) return lk.miniCard.stream;
        try {
            const canvas = document.createElement('canvas');
            canvas.width = 640;
            canvas.height = 360;
            if (typeof canvas.captureStream !== 'function') return null;
            const stream = canvas.captureStream(1);
            lk.miniCard = { canvas, stream };
            return stream;
        } catch (e) {
            return null;
        }
    },

    drawMiniPlaceholder() {
        const card = lk.miniCard;
        const ctx = card && card.canvas.getContext('2d');
        if (!ctx) return;
        const { width, height } = card.canvas;
        const full = String(this.room.title || 'Live class');
        ctx.fillStyle = '#111827';
        ctx.fillRect(0, 0, width, height);
        ctx.textAlign = 'center';
        ctx.fillStyle = '#f87171';
        ctx.font = '600 26px system-ui, sans-serif';
        ctx.fillText('● LIVE', width / 2, height / 2 - 40);
        ctx.fillStyle = '#ffffff';
        ctx.font = '600 30px system-ui, sans-serif';
        let title = full;
        while (title.length > 4 && ctx.measureText(title + '…').width > width - 60) title = title.slice(0, -1);
        ctx.fillText(title === full ? full : title.trimEnd() + '…', width / 2, height / 2 + 10);
        ctx.fillStyle = '#9ca3af';
        ctx.font = '22px system-ui, sans-serif';
        ctx.fillText('No video right now. You are still in the class', width / 2, height / 2 + 55);
        const track = card.stream.getVideoTracks()[0];
        if (track && typeof track.requestFrame === 'function') track.requestFrame();
    },

    toggleMini() {
        if (this.mini.active) this.closeMini();
        else this.openMini();
    },

    /**
     * Inside a click, or by itself when I leave the page (quiet: the browser's own
     * "open the mini window" action, or switching away — browsers that do not allow
     * it without a tap just say no, and nothing is shown).
     */
    openMini(quiet = false) {
        const el = this.$refs.pipVideo;
        if (!el || !this.mini.supported || !this.inCall || this.mini.active) return;
        this.syncMini();
        if (el.paused) el.play().catch(() => {});
        const fail = () => {
            if (!quiet) this.flash('The mini window could not open in this browser. Update it, or use Chrome or Safari.', 7000);
        };
        const open = () => {
            try {
                if (document.pictureInPictureEnabled && el.requestPictureInPicture) el.requestPictureInPicture().catch(fail);
                else if (el.webkitSetPresentationMode) el.webkitSetPresentationMode('picture-in-picture');
            } catch (e) {
                fail();
            }
        };
        // Straight away while the click still counts; a video that is not ready yet opens as soon as it is.
        if (el.readyState >= 1) open();
        else el.addEventListener('loadedmetadata', open, { once: true });
    },

    closeMini(quiet = false) {
        const el = this.$refs.pipVideo;
        this.mini.active = false;
        if (!el) return;
        try {
            if (document.pictureInPictureElement === el) document.exitPictureInPicture().catch(() => {});
            else if (el.webkitPresentationMode === 'picture-in-picture') el.webkitSetPresentationMode('inline');
        } catch (e) { /* already closed */ }
        if (quiet && !this.inCall) this.setMiniSource(null);
    },

    toggleMiniAuto() {
        this.mini.auto = !this.mini.auto;
        try { window.localStorage.setItem('classroom.miniAuto', this.mini.auto ? '1' : '0'); } catch (e) { /* storage unavailable */ }
        this.flash(this.mini.auto
            ? 'The mini window now opens by itself when you switch to another app or tab.'
            : 'The mini window opens only from ⚙ → Mini window.');
    },

    /** The browser opened or closed the mini window (our button, its own controls, or switching apps). */
    onMiniChange(active) {
        this.mini.active = !!active;
        if (active) this.syncMini();
    },

    /** First call on a phone: say once how to keep the class going while using other apps. */
    miniTip() {
        if (!this.mini.supported || this.canHover) return;
        try {
            if (window.localStorage.getItem('classroom.miniTip')) return;
            window.localStorage.setItem('classroom.miniTip', '1');
        } catch (e) {
            return;
        }
        this.flash('Tip: switch to another app and the class keeps going in a small floating window (or ⚙ → Mini window).', 9000);
    },

    /** Mic / camera / hang-up buttons in the browser's own mini window and media controls. */
    setupMediaSession() {
        const ms = navigator.mediaSession;
        if (!ms) return;
        const set = (action, handler) => {
            try { ms.setActionHandler(action, handler); } catch (e) { /* action not supported here */ }
        };
        set('togglemicrophone', () => this.toggleMic());
        set('togglecamera', () => this.toggleCamera());
        set('hangup', () => { if (this.inCall) this.leaveCall(); });
        // Chrome opens the mini window by itself when I switch tab or app during the call.
        set('enterpictureinpicture', () => { if (this.mini.auto) this.openMini(true); });
        try {
            if (typeof MediaMetadata !== 'undefined') ms.metadata = new MediaMetadata({ title: this.room.title || 'Live class', artist: 'Live class' });
        } catch (e) { /* metadata not supported */ }
    },

    syncMediaSession() {
        const ms = navigator.mediaSession;
        if (!ms) return;
        try {
            if (typeof ms.setMicrophoneActive === 'function') ms.setMicrophoneActive(this.media.mic);
            if (typeof ms.setCameraActive === 'function') ms.setCameraActive(this.media.cam);
        } catch (e) { /* not supported */ }
    },

    /** A shared tab plays as it is (it cannot contain this page); a window or the whole screen goes through drawShareView. */
    ownSharePreview(pub) {
        return this.shareSurface(pub && pub.track ? pub.track.mediaStreamTrack : null) === 'browser';
    },

    shareSurface(track) {
        return track && typeof track.getSettings === 'function' ? track.getSettings().displaySurface || '' : '';
    },

    // --- My own whole-screen / window share, without the mirror ---------------
    // Showing the whole screen on that same screen films itself again and again.
    // Zoom hides its own window from the capture; a web page cannot, so each frame
    // is drawn with the spot where this page shows it blacked out: I see my screen
    // live, and the copy of this page inside it has an empty stage — no tunnel.
    syncShareSnap(pub) {
        const track = this.media.screen && pub && pub.track ? pub.track.mediaStreamTrack : null;
        if (!track || this.shareSurface(track) === 'browser') {
            this.stopShareSnap();
            return;
        }
        if (lk.shareSnap && lk.shareSnap.track === track) return;
        this.stopShareSnap();
        const video = document.createElement('video');
        video.muted = true;
        video.playsInline = true;
        video.srcObject = new MediaStream([track]);
        video.play().catch(() => {});
        lk.shareSnap = { track, video, raf: null, last: 0 };
        this.shareSnap.ready = false;
        this.drawShareView();
    },

    /** About 15 frames a second while this page is on screen (the browser pauses it when hidden). */
    drawShareView() {
        const snap = lk.shareSnap;
        if (!snap) return;
        snap.raf = requestAnimationFrame(() => this.drawShareView());
        const now = performance.now();
        const { video } = snap;
        const w = video.videoWidth;
        const h = video.videoHeight;
        if (now - snap.last < 66 || !w || !h) return;
        snap.last = now;
        const canvases = Array.from(this.$root.querySelectorAll('canvas[data-share-snapshot]')).filter((c) => c.offsetParent !== null);
        if (!canvases.length) return;
        const scale = Math.min(1, 1600 / w);
        const cw = Math.round(w * scale);
        const ch = Math.round(h * scale);
        const holes = this.shareHoles(canvases, snap.track, w, h);
        canvases.forEach((c) => {
            if (c.width !== cw || c.height !== ch) {
                c.width = cw;
                c.height = ch;
            }
            const ctx = c.getContext('2d');
            ctx.drawImage(video, 0, 0, cw, ch);
            ctx.fillStyle = '#030712';
            holes.forEach(([x, y, hw, hh]) => ctx.fillRect(x * scale, y * scale, hw * scale, hh * scale));
        });
        if (!this.shareSnap.ready) this.shareSnap.ready = true;
    },

    /**
     * Where my share is drawn on this page, in the captured frame's pixels: page
     * position on the monitor (or in the window) from the window's position and its
     * toolbar height, plus a margin for the few pixels that cannot be known exactly.
     */
    shareHoles(canvases, track, w, h) {
        const sideX = Math.max(0, (window.outerWidth - window.innerWidth) / 2);
        const topY = Math.max(0, window.outerHeight - window.innerHeight - sideX);
        const fits = (width, height) => Math.abs((h * width) / w - height) <= height * 0.03;
        let unit;
        let ox;
        let oy;
        // Not every browser says what was picked, so the frame's shape tells: this monitor
        // or this browser window (anything else cannot contain this page — nothing to hide).
        if (this.shareSurface(track) !== 'window' && fits(screen.width, screen.height)) {
            unit = w / screen.width;
            const left = screen.left ?? screen.availLeft ?? 0;
            const top = screen.top ?? screen.availTop ?? 0;
            ox = (window.screenX - left + sideX) * unit;
            oy = (window.screenY - top + topY) * unit;
        } else if (fits(window.outerWidth, window.outerHeight)) {
            unit = w / window.outerWidth;
            ox = sideX * unit;
            oy = topY * unit;
        } else {
            return [];
        }
        const pad = 16;

        return canvases.map((c) => {
            const r = c.getBoundingClientRect();
            return [ox + (r.left - pad) * unit, oy + (r.top - pad) * unit, (r.width + pad * 2) * unit, (r.height + pad * 2) * unit];
        });
    },

    stopShareSnap() {
        const snap = lk.shareSnap;
        if (snap) {
            cancelAnimationFrame(snap.raf);
            snap.video.srcObject = null;
        }
        lk.shareSnap = null;
        this.shareSnap.ready = false;
    },

    pin(tile) {
        this.pinnedId = this.pinnedId === tile.id ? null : tile.id;
        if (this.pinnedId) this.layout = 'speaker';
        this.$nextTick(() => this.attachVideos());
    },

    toggleStrip() {
        this.stripOpen = !this.stripOpen;
        try { window.localStorage.setItem('classroom.strip', this.stripOpen ? '1' : '0'); } catch (e) { /* storage unavailable */ }
        this.$nextTick(() => this.attachVideos());
    },

    setLayout(layout) {
        this.layout = layout === 'grid' ? 'grid' : 'speaker';
        this.$nextTick(() => this.attachVideos());
    },

    toggleFullscreen() {
        // The whole classroom, not just the video: the control bar, chat and people stay
        // reachable (with only the stage in full screen they were hidden until leaving).
        const el = this.$root;
        if (!el || !this.fullscreenSupported) return;
        if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
        else el.requestFullscreen().catch(() => this.flash('Full screen is not available here.'));
    },

    async enableAudio() {
        try {
            await lk.room.startAudio();
            this.audioBlocked = false;
            if (this.loud) this.applyLoud();
        } catch (e) {
            this.flash('Your browser still blocks sound. Click anywhere on the page and try again.');
        }
    },

    onData(payload, topic, participant) {
        if (topic !== DATA_TOPIC && topic !== REACTION_TOPIC && topic !== BOARD_TOPIC && topic !== CAPTION_TOPIC) return;
        let msg;
        try {
            msg = JSON.parse(new TextDecoder().decode(payload));
        } catch (e) {
            return; // ignore malformed packets
        }
        if (!msg) return;

        if (topic === REACTION_TOPIC) {
            if (!participant || !REACTIONS.includes(msg.e)) return;
            // One per sender per REACTION_GAP_MS, whatever a modified client sends.
            const now = Date.now();
            if (now - (this.reactionSeen[participant.identity] || 0) < REACTION_GAP_MS) return;
            this.reactionSeen[participant.identity] = now;
            this.showReaction(msg.e, participant.name || 'Someone');
            return;
        }

        if (topic === BOARD_TOPIC) {
            this.onBoardPacket(msg, participant);
            return;
        }

        if (topic === CAPTION_TOPIC) {
            if (!participant || typeof msg.t !== 'string') return;
            this.addCaption(participant.identity, participant.name || 'Someone', msg.t, !!msg.f);
            return;
        }

        if (msg.t === 'ask') {
            this.onAskToTurnOn(msg.k, participant);
            return;
        }

        // Signals only: the content always comes from Laravel.
        if (msg.t === 'feed' || msg.t === 'rights') this.pollNow();
        if (msg.t === 'board') this.fetchBoard();
    },

    // --- Polls & quizzes ---------------------------------------------------
    applyPolls(polls, firstLoad = false) {
        if (!firstLoad) {
            const known = new Set(this.polls.map((p) => p.id));
            const fresh = polls.find((p) => p.is_open && !known.has(p.id));
            if (fresh && !this.isManager) {
                this.flash('📊 New poll: ' + fresh.question, 7000);
                if (!(this.panelVisible && this.tab === 'polls')) this.unread.polls++;
            }
        }
        this.polls = polls;
    },

    get unreadTotal() {
        return this.unread.chat + this.unread.qa + this.unread.polls;
    },

    get openPoll() {
        return this.polls.find((p) => p.is_open) || null;
    },

    pollPercent(poll, i) {
        if (!poll.results || !poll.total) return 0;
        return Math.round((poll.results[i] * 100) / poll.total);
    },

    async runPoll(key, url, body) {
        if (!url || this.pollBusy) return false;
        this.pollBusy = key;
        try {
            const { ok, data } = await this.post(url, body);
            if (!ok) {
                const message = errorMessage(data, 'That did not work. Try again.');
                if (key === 'create') this.pollDraft.error = message;
                else this.flash(message, 7000);
                return false;
            }
            if (data && Array.isArray(data.polls)) this.polls = data.polls;
            this.nudge('feed');
            return true;
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
            return false;
        } finally {
            this.pollBusy = null;
        }
    },

    vote(poll, i) {
        if (!poll.is_open || poll.my_vote !== null || !this.urls.pollVote) return;
        this.runPoll('vote:' + poll.id, this.urls.pollVote.replace('__ID__', poll.id), { option: i });
    },

    addPollOption() {
        if (this.pollDraft.options.length < this.pollMaxOptions) this.pollDraft.options.push('');
    },

    removePollOption(i) {
        if (this.pollDraft.options.length <= 2) return;
        this.pollDraft.options.splice(i, 1);
        if (this.pollDraft.correct === i) this.pollDraft.correct = null;
        else if (this.pollDraft.correct !== null && this.pollDraft.correct > i) this.pollDraft.correct--;
    },

    async createPoll() {
        const draft = this.pollDraft;
        draft.error = '';
        // Drop blank options here, so the "right answer" still points at the same text.
        const options = [];
        let correct = null;
        draft.options.forEach((text, i) => {
            if (!String(text).trim()) return;
            if (draft.correct === i) correct = options.length;
            options.push(text);
        });
        const ok = await this.runPoll('create', this.urls.studio && this.urls.studio.pollStore, {
            question: draft.question,
            options,
            correct_option: correct,
        });
        if (ok) this.pollDraft = { question: '', options: ['', ''], correct: null, error: '' };
    },

    closePoll(poll) {
        const url = this.urls.studio && this.urls.studio.pollClose;
        if (url) this.runPoll('close:' + poll.id, url.replace('__ID__', poll.id), {});
    },

    // --- Whiteboard --------------------------------------------------------
    get canDraw() {
        return this.inCall && this.board.active && (this.isManager || this.board.all_can_draw);
    },

    applyBoard(state) {
        const wasActive = this.board.active;
        this.board = { active: !!state.active, all_can_draw: !!state.all_can_draw, version: state.version | 0 };
        if (!this.board.active) {
            if (wasActive) this.$nextTick(() => this.attachVideos());
            return;
        }
        if (!wasActive) {
            this.bringToFront();
            if (!this.isManager && this.inCall) this.flash('The host opened the whiteboard.');
        }
        // A clear / undo raises the version: reload everything. Otherwise top up now and then.
        if (this.board.version !== wb.version) this.fetchBoard(true);
        else if (Date.now() - wb.lastFetch > 30000) this.fetchBoard();
    },

    /** Load the saved strokes (all of them after a version change, else only new ones). */
    async fetchBoard(full = false) {
        if (!this.urls.board || !this.board.active) return;
        if (wb.loading) { wb.reloadAgain = true; return; }
        wb.loading = true;
        wb.lastFetch = Date.now();
        try {
            let after = full ? 0 : wb.lastId;
            let strokes = full ? [] : wb.strokes;
            let version = null;
            for (let page = 0; page < 20; page++) {
                const response = await fetch(this.urls.board + '?after=' + after, { headers: jsonHeaders(), credentials: 'same-origin' });
                const data = await readJson(response);
                if (!response.ok || !data) return;
                version = data.version;
                strokes = strokes.concat((data.strokes || []).filter(isValidStroke));
                if (strokes.length) after = strokes[strokes.length - 1].id;
                if (!data.more) break;
            }
            wb.strokes = strokes;
            wb.lastId = strokes.length ? strokes[strokes.length - 1].id : 0;
            if (version !== null) wb.version = version;
            // Saved strokes replace the live copies that were drawn while they travelled.
            strokes.forEach((st) => { delete wb.live[st.uid]; });
            wb.pending = wb.pending.filter((st) => !strokes.some((x) => x.uid === st.uid));
            this.boardMine = strokes.filter((st) => st.user_id === this.viewer.id).length;
            this.rebuildBoard();
        } catch (e) {
            /* offline: the next feed or nudge retries */
        } finally {
            wb.loading = false;
            if (wb.reloadAgain) { wb.reloadAgain = false; this.fetchBoard(); }
        }
    },

    /** Called by x-init when the board canvas is shown. */
    mountBoard() {
        const canvas = this.$refs.boardCanvas;
        const box = this.$refs.boardBox;
        if (!canvas || !box) return;
        if (wb.observer) wb.observer.disconnect();
        wb.canvas = canvas;
        wb.box = box;
        wb.ctx = canvas.getContext('2d');
        wb.base = document.createElement('canvas');
        wb.baseCtx = wb.base.getContext('2d');
        wb.observer = new ResizeObserver(() => this.layoutBoard());
        wb.observer.observe(box);
        this.layoutBoard();
        this.fetchBoard(wb.version !== this.board.version);
    },

    layoutBoard() {
        if (!wb.canvas || !wb.box || !wb.canvas.isConnected) return;
        const fit = fitBoard(wb.box.clientWidth, wb.box.clientHeight);
        const dpr = Math.min(window.devicePixelRatio || 1, 2);
        Object.assign(wb.canvas.style, { left: fit.x + 'px', top: fit.y + 'px', width: fit.w + 'px', height: fit.h + 'px' });
        wb.canvas.width = wb.base.width = Math.round(fit.w * dpr);
        wb.canvas.height = wb.base.height = Math.round(fit.h * dpr);
        this.rebuildBoard();
    },

    /** Repaint the saved strokes into the cached base layer, then the screen. */
    rebuildBoard() {
        if (!wb.baseCtx || !wb.base.width) return;
        paintBoard(wb.baseCtx, wb.strokes, wb.base.width, wb.base.height);
        this.renderBoard();
    },

    /** Base layer + strokes still in flight (mine being saved, others' live ones, the one I am drawing). */
    renderBoard() {
        if (wb.frame) return;
        wb.frame = requestAnimationFrame(() => {
            wb.frame = null;
            if (!wb.ctx || !wb.canvas || !wb.canvas.isConnected) return;
            const { width, height } = wb.canvas;
            wb.ctx.drawImage(wb.base, 0, 0);
            wb.pending.forEach((st) => drawStroke(wb.ctx, st, width, height));
            Object.values(wb.live).forEach((st) => drawStroke(wb.ctx, st, width, height));
            if (wb.drawing) drawStroke(wb.ctx, wb.drawing, width, height);
        });
    },

    boardDown(e) {
        if (!this.canDraw || !wb.canvas || (e.button !== undefined && e.button > 0)) return;
        e.preventDefault();
        try { wb.canvas.setPointerCapture(e.pointerId); } catch (err) { /* old browser */ }
        const eraser = this.boardTool.eraser;
        const rect = wb.canvas.getBoundingClientRect();
        const start = toBoard(e.clientX, e.clientY, rect);
        const tool = eraser ? 'eraser' : this.boardTool.shape;

        if (tool === 'text') {
            // Type where you clicked; Enter puts the text on the board.
            this.boardText = { open: true, value: '', x: start[0], y: start[1], left: e.clientX - rect.left + wb.canvas.offsetLeft, top: e.clientY - rect.top + wb.canvas.offsetTop };
            this.$nextTick(() => this.$refs.boardTextInput && this.$refs.boardTextInput.focus());
            return;
        }

        const shape = SHAPES.includes(tool) ? tool : null;
        const highlighter = tool === 'highlighter';
        wb.drawing = {
            uid: newStrokeId(),
            user_id: this.viewer.id,
            c: eraser ? BOARD_COLOURS[BOARD_COLOURS.length - 1] : this.boardTool.colour,
            w: eraser ? ERASER_SIZE : (highlighter ? Math.min(80, this.boardTool.size * 3) : this.boardTool.size),
            p: shape ? shapePoints(shape, start[0], start[1], start[0], start[1]) : start,
            s: shape ? 1 : 0,
            h: highlighter ? 1 : 0,
            f: shape && this.boardTool.fill && CLOSED_SHAPES.includes(shape) ? 1 : 0,
            shape,
            origin: start,
        };
        wb.sendFrom = 0;
        // Shapes are sent once finished; pen lines stream as they are drawn.
        if (!shape) this.scheduleBoardSend();
        this.renderBoard();
    },

    boardMove(e) {
        if (!wb.drawing) return;
        const rect = wb.canvas.getBoundingClientRect();
        if (wb.drawing.shape) {
            const [x, y] = toBoard(e.clientX, e.clientY, rect);
            wb.drawing.p = shapePoints(wb.drawing.shape, wb.drawing.origin[0], wb.drawing.origin[1], x, y);
            this.renderBoard();
            return;
        }
        const events = typeof e.getCoalescedEvents === 'function' ? e.getCoalescedEvents() : [e];
        let added = false;
        (events.length ? events : [e]).forEach((ev) => {
            const [x, y] = toBoard(ev.clientX, ev.clientY, rect);
            added = addPoint(wb.drawing, x, y) || added;
        });
        if (added) {
            this.scheduleBoardSend();
            this.renderBoard();
        }
    },

    async boardUp() {
        const stroke = wb.drawing;
        if (!stroke) return;
        wb.drawing = null;
        const isEraser = stroke.c === BOARD_COLOURS[BOARD_COLOURS.length - 1];
        // Smart pen: a nearly straight line, box or circle becomes a clean one.
        const tidy = !stroke.shape && !isEraser && !stroke.h && this.boardTool.smart ? recogniseShape(stroke.p) : null;
        if (tidy) {
            stroke.p = tidy.p;
            stroke.s = 1;
        }
        if (stroke.shape || tidy) this.sendBoardShape(stroke);
        else this.sendBoardPoints(stroke);
        await this.saveBoardStroke(stroke);
    },

    /** Put the text typed on the board. */
    async commitBoardText() {
        const text = this.boardText.value.replace(/\s+/g, ' ').trim().slice(0, TEXT_MAX);
        const at = [this.boardText.x, this.boardText.y];
        this.boardText = { open: false, value: '', x: 0, y: 0, left: 0, top: 0 };
        if (!text || !this.canDraw) return;
        // Letter size from the pen size: thin / medium / thick.
        const size = { [PEN_SIZES.thin]: 22, [PEN_SIZES.medium]: 34, [PEN_SIZES.thick]: 56 }[this.boardTool.size] || 34;
        const stroke = { uid: newStrokeId(), user_id: this.viewer.id, c: this.boardTool.colour, w: size, p: at, t: text };
        this.sendBoardShape(stroke);
        await this.saveBoardStroke(stroke);
    },

    cancelBoardText() {
        this.boardText = { open: false, value: '', x: 0, y: 0, left: 0, top: 0 };
    },

    /** Keep a finished stroke on screen while Laravel saves it; tell the others. */
    async saveBoardStroke(stroke) {
        wb.pending.push(stroke);
        this.renderBoard();
        const body = { uid: stroke.uid, c: stroke.c, w: stroke.w, p: stroke.p };
        ['s', 'h', 'f'].forEach((k) => { if (stroke[k]) body[k] = 1; });
        if (stroke.t) body.t = stroke.t;
        try {
            const { ok, data } = await this.post(this.urls.boardStroke, body);
            if (!ok) {
                wb.pending = wb.pending.filter((st) => st !== stroke);
                this.renderBoard();
                this.flash(errorMessage(data, 'Your drawing could not be saved.'), 7000);
                return;
            }
            this.nudge('board');
            this.fetchBoard();
        } catch (e) {
            wb.pending = wb.pending.filter((st) => st !== stroke);
            this.renderBoard();
            this.flash('Could not reach the server. The last line was not saved.', 7000);
        }
    },

    scheduleBoardSend() {
        if (wb.sendTimer) return;
        wb.sendTimer = setTimeout(() => {
            wb.sendTimer = null;
            if (wb.drawing) this.sendBoardPoints(wb.drawing);
        }, BOARD_SEND_MS);
    },

    /** Stream the new points of a stroke to everyone (drawn at once on their screens). */
    sendBoardPoints(stroke) {
        const room = lk.room;
        const from = Math.min(wb.sendFrom, stroke.p.length);
        const points = stroke.p.slice(from);
        wb.sendFrom = stroke.p.length;
        if (!room || this.lkState !== 'connected' || !points.length) return;
        try {
            const bytes = new TextEncoder().encode(JSON.stringify({ u: stroke.uid, c: stroke.c, w: stroke.w, h: stroke.h ? 1 : 0, i: from, p: points }));
            room.localParticipant.publishData(bytes, { reliable: true, topic: BOARD_TOPIC }).catch(() => {});
        } catch (e) { /* not connected */ }
    },

    /** A finished shape (or a tidied pen line) replaces whatever others saw of it so far. */
    sendBoardShape(stroke) {
        const room = lk.room;
        if (!room || this.lkState !== 'connected') return;
        try {
            const msg = { u: stroke.uid, c: stroke.c, w: stroke.w, s: stroke.t ? 0 : 1, f: stroke.f ? 1 : 0, i: 0, r: 1, p: stroke.p };
            if (stroke.t) msg.t = stroke.t;
            const bytes = new TextEncoder().encode(JSON.stringify(msg));
            room.localParticipant.publishData(bytes, { reliable: true, topic: BOARD_TOPIC }).catch(() => {});
        } catch (e) { /* not connected */ }
    },

    /** Someone else's pen: only the host, or anyone while the host lets everyone draw. */
    onBoardPacket(msg, participant) {
        if (!participant || !this.board.active || typeof msg.u !== 'string' || msg.u.length > 40) return;
        let role = '';
        try { role = JSON.parse(participant.metadata || '{}').role; } catch (e) { role = ''; }
        if (role !== 'host' && !this.board.all_can_draw) return;
        const chunk = { c: msg.c, w: msg.w, p: msg.p, t: msg.t };
        if (!isValidStroke(chunk) || !Number.isInteger(msg.i) || msg.i < 0) return;
        if (wb.strokes.some((st) => st.uid === msg.u)) return; // already saved
        if (msg.r) {
            // A whole shape: replaces the live copy.
            wb.live[msg.u] = { uid: msg.u, c: msg.c, w: msg.w, s: msg.s ? 1 : 0, f: msg.f ? 1 : 0, t: msg.t, p: msg.p.slice(0, 3000), at: Date.now() };
            this.renderBoard();
            return;
        }
        let stroke = wb.live[msg.u];
        if (!stroke) {
            // Only start from the first packet (a stroke joined midway would jump).
            if (msg.i !== 0) return;
            stroke = wb.live[msg.u] = { uid: msg.u, c: msg.c, w: msg.w, h: msg.h ? 1 : 0, p: [], at: 0 };
        }
        if (msg.i !== stroke.p.length || stroke.p.length + msg.p.length > 3000) return;
        stroke.p.push(...msg.p);
        stroke.at = Date.now();
        // Forget live strokes whose owner never saved them (left, or lost the connection).
        Object.keys(wb.live).forEach((k) => { if (Date.now() - wb.live[k].at > 20000) delete wb.live[k]; });
        this.renderBoard();
    },

    setBoardColour(colour) {
        this.boardTool.colour = colour;
        this.boardTool.eraser = false;
    },

    setBoardShape(shape) {
        this.boardTool.shape = shape;
        this.boardTool.eraser = false;
    },

    async undoBoard() {
        const mine = wb.strokes.filter((st) => st.user_id === this.viewer.id);
        const last = mine[mine.length - 1];
        if (!last || this.boardBusy || !this.urls.boardStrokeDestroy) return;
        this.boardBusy = 'undo';
        try {
            const response = await fetch(this.urls.boardStrokeDestroy.replace('__ID__', last.id), {
                method: 'DELETE', headers: jsonHeaders(), credentials: 'same-origin',
            });
            const data = await readJson(response);
            if (!response.ok) {
                this.flash(errorMessage(data, 'Could not undo.'), 6000);
                return;
            }
            wb.strokes = wb.strokes.filter((st) => st !== last);
            this.boardMine = Math.max(0, this.boardMine - 1);
            if (data && Number.isInteger(data.version)) wb.version = data.version;
            this.rebuildBoard();
            this.nudge('board');
            this.nudge('feed');
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 6000);
        } finally {
            this.boardBusy = null;
        }
    },

    /** Host switches: { active }, { all_can_draw } or { clear: true }. */
    async setBoard(switches) {
        const url = this.urls.studio && this.urls.studio.board;
        if (!url || this.boardBusy) return;
        this.boardBusy = 'switch';
        try {
            const { ok, data } = await this.post(url, switches);
            if (!ok) {
                this.flash(errorMessage(data, 'The whiteboard could not be changed.'), 7000);
                return;
            }
            this.applyBoard(data);
            this.nudge('feed');
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
        } finally {
            this.boardBusy = null;
        }
    },

    toggleBoard() {
        if (!this.inCall) return;
        this.setBoard({ active: !this.board.active });
    },

    askClearBoard() {
        this.openConfirm('clear-board', 'Clear the whiteboard?', 'Everything on the board is erased for everyone.', 'Clear board');
    },

    // --- Breakout rooms ----------------------------------------------------
    /** Reconnect to breakout room n (null = the main room) with a fresh token from Laravel. */
    async moveToRoom(n) {
        if (this.moving || !this.urls.token) return;
        this.moving = true;
        const keep = { mic: this.media.mic, cam: this.media.cam };
        this.flash(n ? 'Moving you to Room ' + n + '…' : 'Going back to the main room…', 4000);
        try {
            const result = await this.requestToken(this.urls.token, n ? { breakout: n } : {});
            if (!(await this.handleTokenResult(result))) return;
            // Chat belongs to the room: start the new room's chat from scratch.
            this.messages = [];
            this.replyingTo = null;
            this.lastId = 0;
            this.cursor = null;
            this.unread.chat = 0;
            await this.connect(result.data.config, false);
            if (this.inCall) {
                if (keep.mic && this.canUseMic) await this.setMic(true, true);
                if (keep.cam && this.canUseCam) await this.setCam(true, true);
            }
        } finally {
            this.moving = false;
            this.pollNow();
        }
    },

    /** Host: open another room's call (null = the main room). */
    visitRoom(n) {
        if (!this.isManager || !this.inCall || n === this.currentBreakout) return;
        this.moveToRoom(n);
    },

    /** People (not hosts) assigned to room n (0 = main room). */
    roomMembers(n) {
        return this.sortedParticipants.filter((p) => p.role !== 'host' && (p.breakout || 0) === n);
    },

    async breakoutRequest(key, url, body) {
        if (!url || this.breakoutBusy) return;
        this.breakoutBusy = key;
        try {
            const { ok, data } = await this.post(url, body);
            if (!ok) {
                this.flash(errorMessage(data, 'Breakout rooms could not be changed.'), 7000);
                return;
            }
            if (data && data.count !== undefined) this.breakouts = { open: !!data.open, count: data.count | 0 };
            this.nudge('feed');
            this.pollNow();
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
        } finally {
            this.breakoutBusy = null;
        }
    },

    setBreakoutCount(count) {
        const n = Math.max(1, Math.min(20, parseInt(count, 10) || 1));
        this.breakoutRequest('count', this.urls.studio && this.urls.studio.breakouts, { count: n });
    },

    shuffleBreakouts() {
        this.breakoutRequest('shuffle', this.urls.studio && this.urls.studio.breakouts, { count: Math.max(1, this.breakouts.count || 2), shuffle: true });
    },

    assignBreakout(p, room) {
        const assignments = {};
        assignments[p.user_id] = parseInt(room, 10) || null;
        this.breakoutRequest('assign:' + p.user_id, this.urls.studio && this.urls.studio.breakouts, { count: Math.max(1, this.breakouts.count), assignments });
    },

    openBreakouts() {
        this.breakoutRequest('open', this.urls.studio && this.urls.studio.breakoutsOpen, {});
    },

    closeBreakouts() {
        this.breakoutRequest('close', this.urls.studio && this.urls.studio.breakoutsClose, {});
    },

    // --- Guest links & waiting room (host) ---------------------------------
    get waitingGuests() {
        return (this.guests && this.guests.waiting) || [];
    },

    async guestRequest(key, url, body = {}) {
        if (!url || this.guestBusy) return null;
        this.guestBusy = key;
        try {
            const { ok, data } = await this.post(url, body);
            if (!ok) {
                this.flash(errorMessage(data, 'That did not work. Try again.'), 7000);
                return null;
            }
            this.pollNow();
            return data || {};
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
            return null;
        } finally {
            this.guestBusy = null;
        }
    },

    async setGuestLink(enabled) {
        const data = await this.guestRequest('link', this.urls.studio && this.urls.studio.guestLink, { enabled });
        if (data && this.guests) {
            this.guests.link = data.guest_link;
            this.guests.waiting_room = data.guest_waiting_room;
            if (enabled && data.guest_link) this.copyGuestLink();
        }
    },

    async setGuestWaitingRoom(on) {
        const data = await this.guestRequest('waiting', this.urls.studio && this.urls.studio.guestLink, { enabled: !!(this.guests && this.guests.link), waiting_room: on });
        if (data && this.guests) this.guests.waiting_room = data.guest_waiting_room;
    },

    async copyGuestLink() {
        const link = this.guests && this.guests.link;
        if (!link) return;
        try {
            await navigator.clipboard.writeText(link);
            this.flash('Guest link copied. Share it with anyone; they join with just a name.');
        } catch (e) {
            window.prompt('Copy the guest link:', link);
        }
    },

    admitGuest(g) {
        const url = this.urls.studio && this.urls.studio.guestAdmit;
        if (url) this.guestRequest('admit:' + g.user_id, url.replace('__ID__', g.user_id));
    },

    denyGuest(g) {
        const url = this.urls.studio && this.urls.studio.guestDeny;
        if (url) this.guestRequest('deny:' + g.user_id, url.replace('__ID__', g.user_id));
    },

    admitAllGuests() {
        this.guestRequest('admit-all', this.urls.studio && this.urls.studio.guestAdmitAll);
    },

    // --- Live captions -------------------------------------------------------
    get captionsSupported() {
        return typeof window !== 'undefined' && !!(window.SpeechRecognition || window.webkitSpeechRecognition);
    },

    get captionLangLabel() {
        const l = CAPTION_LANGS.find((x) => x.code === this.captions.lang);
        return l ? l.label : '';
    },

    openCaptions() {
        this.captions.open = true;
    },

    /** Caption my speech in this language ('' = stop). */
    setCaptionLang(code) {
        if (code && !CAPTION_LANGS.some((l) => l.code === code)) return;
        if (code && !this.captionsSupported) {
            this.captions.error = 'This browser cannot turn speech into text. Use Chrome, Edge or Safari.';
            return;
        }
        this.captions.error = '';
        this.captions.lang = code;
        if (code) this.captions.show = true;
        this.stopRecognition();
        this.syncCaptions();
    },

    /** Recognition runs only while I am in the call with my microphone on. */
    syncCaptions() {
        const want = !!this.captions.lang && this.inCall && this.media.mic;
        if (want && !cap.running) this.startRecognition();
        else if (!want && cap.running) this.stopRecognition();
    },

    startRecognition() {
        const Rec = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!Rec) return;
        const rec = new Rec();
        rec.lang = this.captions.lang;
        rec.continuous = true;
        rec.interimResults = true;
        rec.onresult = (event) => {
            let interim = '';
            for (let i = event.resultIndex; i < event.results.length; i++) {
                const text = String(event.results[i][0].transcript || '').trim();
                if (!text) continue;
                if (event.results[i].isFinal) this.sendCaption(text, true);
                else interim += (interim ? ' ' : '') + text;
            }
            // Words in progress: at most a few updates a second.
            if (interim && Date.now() - cap.lastInterim > 400) {
                cap.lastInterim = Date.now();
                this.sendCaption(interim, false);
            }
        };
        rec.onerror = (e) => {
            if (e && (e.error === 'not-allowed' || e.error === 'service-not-allowed')) {
                this.captions.error = 'Captions need permission to use the microphone for speech recognition.';
                this.captions.lang = '';
            } else if (e && e.error === 'language-not-supported') {
                this.captions.error = 'This browser cannot caption ' + this.captionLangLabel + '. Try Chrome.';
                this.captions.lang = '';
            }
        };
        // Browsers stop listening after a pause: start again while captions are wanted.
        rec.onend = () => {
            cap.running = false;
            cap.rec = null;
            clearTimeout(cap.restart);
            cap.restart = setTimeout(() => this.syncCaptions(), 300);
        };
        try {
            rec.start();
            cap.rec = rec;
            cap.running = true;
        } catch (e) {
            cap.running = false;
        }
    },

    stopRecognition() {
        clearTimeout(cap.restart);
        const rec = cap.rec;
        cap.rec = null;
        cap.running = false;
        if (rec) {
            rec.onend = null;
            try { rec.abort(); } catch (e) { /* already stopped */ }
        }
    },

    sendCaption(text, final) {
        const t = text.slice(0, CAPTION_MAX);
        this.addCaption(this.viewer.identity || 'me', 'You', t, final);
        const room = lk.room;
        if (!room || this.lkState !== 'connected') return;
        try {
            const bytes = new TextEncoder().encode(JSON.stringify({ t, f: final ? 1 : 0 }));
            room.localParticipant.publishData(bytes, { reliable: final, topic: CAPTION_TOPIC }).catch(() => {});
        } catch (e) { /* not connected */ }
    },

    addCaption(identity, name, text, final) {
        const t = String(text).replace(/\s+/g, ' ').trim().slice(0, CAPTION_MAX);
        if (!t) return;
        const now = Date.now();
        const others = this.captionLines.filter((l) => l.identity !== identity);
        // The newest three speakers are shown.
        this.captionLines = [...others, { identity, name, text: t, final, at: now }].slice(-3);
        if (final) {
            this.transcript.push({ name, text: t, at: now });
            if (this.transcript.length > 5000) this.transcript.shift();
        }
    },

    downloadTranscript() {
        if (!this.transcript.length) {
            this.flash('Nothing has been captioned yet.');
            return;
        }
        const pad = (n) => String(n).padStart(2, '0');
        const line = (l) => {
            const d = new Date(l.at);
            return '[' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds()) + '] ' + l.name + ': ' + l.text;
        };
        const text = (this.room.title || 'Class') + ': transcript\n\n' + this.transcript.map(line).join('\n') + '\n';
        const url = URL.createObjectURL(new Blob([text], { type: 'text/plain;charset=utf-8' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = 'transcript-' + new Date().toISOString().slice(0, 10) + '.txt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    },

    // --- Raise hand & reactions ------------------------------------------
    async toggleHand() {
        if (!this.inCall || this.handBusy || !this.urls.hand) return;
        const raised = !this.myHandRaised;
        const me = this.participants.find((p) => p.is_me);
        const before = me ? me.hand_raised_at : undefined;
        if (me) me.hand_raised_at = raised ? new Date().toISOString() : undefined;
        this.handBusy = true;
        try {
            const { ok, data } = await this.post(this.urls.hand, { raised });
            if (!ok) {
                if (me) me.hand_raised_at = before;
                this.flash(errorMessage(data, 'Your hand could not be changed. Try again.'), 7000);
                return;
            }
            this.nudge('feed');
            this.pollNow();
        } catch (e) {
            if (me) me.hand_raised_at = before;
            this.flash('Could not reach the server. Try again.', 7000);
        } finally {
            this.handBusy = false;
        }
    },

    lowerHand(p) {
        const url = this.urls.studio && this.urls.studio.lowerHand;
        if (!url) return;
        this.moderate('hand:' + p.user_id, url.replace('__ID__', p.user_id), {});
    },

    lowerAllHands() {
        this.moderate('hands', this.urls.studio && this.urls.studio.lowerHands, {}, (d) => d.message || '');
    },

    react(emoji) {
        const room = lk.room;
        if (!this.inCall || !room || !REACTIONS.includes(emoji)) return;
        const now = Date.now();
        if (now - this.lastReactionAt < REACTION_GAP_MS) return;
        this.lastReactionAt = now;
        this.showReaction(emoji, 'You');
        try {
            const bytes = new TextEncoder().encode(JSON.stringify({ e: emoji }));
            room.localParticipant.publishData(bytes, { reliable: false, topic: REACTION_TOPIC }).catch(() => {});
        } catch (e) { /* not connected */ }
    },

    showReaction(emoji, name) {
        const id = ++this.floatSeq;
        // Keep the stage readable when a whole class reacts at once.
        if (this.floating.length >= 25) this.floating.shift();
        this.floating.push({ id, emoji, name, left: 4 + Math.random() * 18 });
        setTimeout(() => { this.floating = this.floating.filter((f) => f.id !== id); }, 3300);
    },

    /** Tell everyone to refresh the feed now (a nudge — Laravel holds the data). */
    nudge(type = 'feed') {
        const room = lk.room;
        if (!room || this.lkState !== 'connected') return;
        try {
            const bytes = new TextEncoder().encode(JSON.stringify({ t: type }));
            room.localParticipant.publishData(bytes, { reliable: true, topic: DATA_TOPIC }).catch(() => {});
        } catch (e) { /* not connected */ }
    },

    applyPermissions(p) {
        this.permissions = { audio: !!p.audio, video: !!p.video, screen: !!p.screen };
    },

    /** The host changed our rights on the SFU: follow at once (Laravel is the source of truth). */
    onLocalPermissionsChanged(local) {
        const mod = lk.mod;
        const perms = local.permissions;
        if (!perms || !mod) return;

        const allowed = new Set((perms.canPublishSources || []).map(Number));
        const any = !!perms.canPublish;
        // TrackSource numbers: CAMERA 1, MICROPHONE 2, SCREEN_SHARE 3 (empty list = all sources).
        const can = (n) => any && (allowed.size === 0 || allowed.has(n));
        const before = { ...this.permissions };
        this.applyPermissions({ audio: can(2), video: can(1), screen: can(3) });

        if (!this.permissions.audio && local.isMicrophoneEnabled) local.setMicrophoneEnabled(false).catch(() => {});
        if (!this.permissions.video && local.isCameraEnabled) local.setCameraEnabled(false).catch(() => {});
        if (!this.permissions.screen && local.isScreenShareEnabled) local.setScreenShareEnabled(false).catch(() => {});

        if (!this.isManager) {
            if (!before.audio && this.permissions.audio) this.flash('The host allowed you to use your microphone.');
            else if (before.audio && !this.permissions.audio) this.flash('The host turned off your microphone.');
            else if (!before.screen && this.permissions.screen) this.flash('The host allowed you to share your screen.');
            else if (!before.video && this.permissions.video) this.flash('The host allowed you to use your camera.');
        }
        this.scheduleRefresh();
    },

    onDisconnected(room, reason) {
        if (lk.room !== room) return; // an old connection
        const mod = lk.mod;
        const R = mod ? mod.DisconnectReason : {};
        const intentional = lk.intentional;
        this.cleanupRoom();
        this.lkState = 'disconnected';
        this.stopPresence();

        // Only a network / server drop reconnects: then my screen share keeps running for it.
        const final = intentional || ['removed', 'ended', 'error'].includes(this.state)
            || [R.PARTICIPANT_REMOVED, R.ROOM_DELETED, R.DUPLICATE_IDENTITY].includes(reason);
        this.releaseLocalTracks(!final);

        if (intentional || ['removed', 'ended', 'error'].includes(this.state)) return;

        if (reason === R.PARTICIPANT_REMOVED) {
            this.enterRemoved();
            this.pollNow();
            return;
        }
        if (reason === R.ROOM_DELETED) {
            // The host ended the class (or a new session is starting) — the feed decides.
            this.state = 'prejoin';
            this.hasLeft = true;
            this.pollNow();
            return;
        }
        if (reason === R.DUPLICATE_IDENTITY) {
            this.state = 'prejoin';
            this.hasLeft = true;
            this.flash('You joined this class from another tab or device, so this window was disconnected.', 9000);
            return;
        }

        this.scheduleRejoin();
    },

    /** Network / server failure: fetch a fresh token and reconnect with backoff. */
    scheduleRejoin() {
        if (this.rejoinAttempts >= MAX_REJOIN_ATTEMPTS) {
            this.sendLeave(false);
            this.fail('Connection lost', 'We could not reconnect you to the class. Check your connection and press Retry.');
            return;
        }
        this.state = 'reconnecting';
        const wait = Math.min(15000, 1000 * Math.pow(2, this.rejoinAttempts));
        this.rejoinAttempts += 1;

        clearTimeout(this.rejoinTimer);
        this.rejoinTimer = setTimeout(async () => {
            if (this.state !== 'reconnecting') return;
            if (!this.online) { this.scheduleRejoin(); return; }

            const result = await this.requestToken(this.urls.token || this.urls.join,
                this.currentBreakout ? { breakout: this.currentBreakout } : {});
            if (this.state !== 'reconnecting') return;
            if (result.network || (!result.ok && result.status >= 500)) { this.scheduleRejoin(); return; }
            if (!(await this.handleTokenResult(result))) return;

            const wasPublishing = { ...lk.lastMedia };
            await this.connect(result.data.config, false);
            if (this.state === 'in_call') {
                this.flash('Reconnected to the class.');
                if (wasPublishing.mic && this.canUseMic) this.setMic(true, true);
                if (wasPublishing.cam && this.canUseCam) this.setCam(true, true);
                if (lk.keptScreen.length) await this.republishKeptScreen();
            }
        }, wait);
    },

    /**
     * After the connection dropped: stop my camera and microphone tracks (they are started
     * again after the reconnect), and keep my screen share running if we are reconnecting.
     */
    releaseLocalTracks(keepScreen) {
        const S = lk.mod ? lk.mod.Track.Source : {};
        this.dropKeptScreen();
        lk.localTracks.forEach((track) => {
            const live = track.mediaStreamTrack && track.mediaStreamTrack.readyState === 'live';
            if (keepScreen && live && (track.source === S.ScreenShare || track.source === S.ScreenShareAudio)) {
                lk.keptScreen.push(track);
            } else {
                try { track.stop(); } catch (e) { /* already stopped */ }
            }
        });
        lk.localTracks.clear();
    },

    /** Reconnected: share the same screen again, without asking (the browser kept the capture). */
    async republishKeptScreen() {
        const room = lk.room;
        const tracks = lk.keptScreen;
        lk.keptScreen = [];
        const live = tracks.filter((t) => t.mediaStreamTrack && t.mediaStreamTrack.readyState === 'live');
        tracks.filter((t) => !live.includes(t)).forEach((t) => { try { t.stop(); } catch (e) { /* ended */ } });
        if (!live.length) return;
        if (!room || !this.canShare) {
            live.forEach((t) => t.stop());
            return;
        }
        this.mediaBusy.screen = true;
        try {
            // Video first, then the screen's sound (LiveKit expects that order).
            live.sort((a, b) => (a.kind === 'video' ? -1 : 1) - (b.kind === 'video' ? -1 : 1));
            for (const track of live) {
                await room.localParticipant.publishTrack(track, track.kind === 'video'
                    ? { source: track.source, degradationPreference: 'maintain-resolution' }
                    : { source: track.source });
            }
            this.flash('Reconnected to the class. Your screen is still being shared.');
        } catch (e) {
            live.forEach((t) => { try { t.stop(); } catch (err) { /* ended */ } });
            this.flash('Reconnected, but your screen share stopped. Press Share screen to share again.', 8000);
        } finally {
            this.mediaBusy.screen = false;
            this.scheduleRefresh();
        }
    },

    /** End a screen share that was kept for a reconnect that is not going to happen. */
    dropKeptScreen() {
        lk.keptScreen.forEach((t) => { try { t.stop(); } catch (e) { /* ended */ } });
        lk.keptScreen = [];
    },

    cleanupRoom() {
        const room = lk.room;
        lk.room = null;
        if (lk.refreshFrame) cancelAnimationFrame(lk.refreshFrame);
        lk.refreshFrame = null;
        if (room) room.removeAllListeners();
        if (this.$refs.audioSink) this.$refs.audioSink.innerHTML = '';
        this.$root.querySelectorAll('video[data-tile-id]').forEach((el) => { el.srcObject = null; el._lkTrack = null; });
        this.setMiniSource(null);
        this.stopShareSnap();
        this.stopLoud();
        this.ask = { open: false, kind: '', from: '' };
        this.tiles = [];
        this.remoteState = {};
        if (room) lk.lastMedia = { mic: this.media.mic, cam: this.media.cam };
        this.media = { mic: false, cam: false, screen: false };
        this.audioBlocked = false;
        this.floating = [];
        this.reactionSeen = {};
        lk.bgProcessor = null;
        this.stopRecognition();
        this.captionLines = [];
        wb.live = {};
        wb.drawing = null;
    },

    /** Close our SFU connection (intentional = no auto-reconnect). */
    disconnect(intentional = true) {
        const room = lk.room;
        if (!room) return;
        lk.intentional = intentional;
        this.cleanupRoom();
        // Stops every track, also ones unpublished but still running (stopLocalTrackOnUnpublish is off).
        this.releaseLocalTracks(false);
        room.disconnect(true).catch(() => {});
    },

    fail(title, text) {
        this.errorTitle = title;
        this.errorText = text || '';
        this.state = 'error';
    },

    async retry() {
        clearTimeout(this.rejoinTimer);
        this.disconnect(true);
        this.stopPresence();
        this.errorTitle = '';
        this.errorText = '';
        this.state = this.room.status === 'live' ? 'prejoin' : this.initialState();
        this.pollNow();
        if (this.room.status === 'live') await this.join();
    },

    enterRemoved() {
        clearTimeout(this.rejoinTimer);
        this.disconnect(true);
        this.stopPresence();
        this.state = 'removed';
        this.panelOpen = false;
    },

    // --- Devices -----------------------------------------------------------
    /** Friendly text for getUserMedia / getDisplayMedia failures. */
    deviceHelp(kind, e) {
        const mod = lk.mod;
        const failure = mod && mod.MediaDeviceFailure ? mod.MediaDeviceFailure.getFailure(e) : null;
        const name = String((e && (e.name || e.message)) || '');
        const noun = kind === 'camera' ? 'camera' : kind === 'screen' ? 'screen' : 'microphone';

        if (!window.isSecureContext || !navigator.mediaDevices) {
            return 'Camera and microphone need a secure (https://) connection. Open the class from its https:// address.';
        }
        if (failure === 'PermissionDenied' || /NotAllowed|Permission/i.test(name)) {
            return 'Your browser blocked the ' + noun + '. Click the camera/lock icon in the address bar, allow access, then try again.';
        }
        if (failure === 'NotFound' || /NotFound|DevicesNotFound/i.test(name)) {
            return 'No ' + noun + ' was found. Connect one, or check that it is switched on.';
        }
        if (failure === 'DeviceInUse' || /NotReadable|TrackStart|in use/i.test(name)) {
            return 'Your ' + noun + ' is being used by another app (Zoom, Teams, another tab). Close it and try again.';
        }
        if (/Overconstrained/i.test(name)) {
            return 'Your ' + noun + ' does not support the requested quality. Choose another device in Settings.';
        }
        if (/insufficient permissions|not allowed to publish/i.test(name)) {
            return 'The host has not allowed you to use your ' + noun + '.';
        }

        return 'The ' + noun + ' could not start. Close other apps that may be using it and try again.';
    },

    async setMic(on, quiet = false) {
        const room = lk.room;
        if (!room || this.mediaBusy.mic) return;
        if (on && !this.canUseMic) { if (!quiet) this.flash(this.mediaLockedText, 7000); return; }
        this.mediaBusy.mic = true;
        this.mediaError = '';
        try {
            await room.localParticipant.setMicrophoneEnabled(on);
        } catch (e) {
            this.mediaError = this.deviceHelp('microphone', e);
        } finally {
            this.mediaBusy.mic = false;
            this.scheduleRefresh();
        }
    },

    async setCam(on, quiet = false) {
        const room = lk.room;
        if (!room || this.mediaBusy.cam) return;
        if (on && !this.canUseCam) { if (!quiet) this.flash(this.mediaLockedText, 7000); return; }
        this.mediaBusy.cam = true;
        this.mediaError = '';
        try {
            await room.localParticipant.setCameraEnabled(on, on ? this.cameraCaptureOptions() : undefined);
            // Turned back on after the phone was turned: film the way it is held now.
            if (on) await this.fitCameraShape();
            // Labels and the full camera list are only readable once the camera is allowed.
            if (on) { this.syncCameraFacing(); this.countCameras(); }
        } catch (e) {
            this.mediaError = this.deviceHelp('camera', e);
        } finally {
            this.mediaBusy.cam = false;
            this.scheduleRefresh();
        }
    },

    /**
     * The camera picture's shape. A phone or tablet held upright films upright
     * (9:16, 720×1280) like every phone video call; turned sideways it films
     * 16:9. Computers film 1080p 16:9. LiveKit's presets carry a 16:9
     * aspectRatio, which made upright phones send a sideways (cropped) picture.
     */
    cameraResolution(mod = lk.mod) {
        if (this.canHover) return mod.VideoPresets.h1080.resolution;
        const upright = window.matchMedia('(orientation: portrait)').matches;
        return upright
            ? { width: 720, height: 1280, frameRate: 30, aspectRatio: 9 / 16 }
            : mod.VideoPresets.h720.resolution;
    },

    /** Phone turned while my camera is on: change the picture's shape without restarting the camera. */
    async fitCameraShape() {
        const room = lk.room;
        const mod = lk.mod;
        if (!room || !mod || this.canHover) return;
        const pub = room.localParticipant.getTrackPublication(mod.Track.Source.Camera);
        const track = pub && !pub.isMuted ? pub.track : null;
        if (!track || typeof track.applyConstraints !== 'function') return;
        const want = this.cameraResolution(mod);
        const now = track.constraints || {};
        if (now.width === want.width && now.height === want.height) return;
        try {
            await track.applyConstraints({ width: want.width, height: want.height, aspectRatio: want.aspectRatio, frameRate: want.frameRate });
        } catch (e) { /* this camera cannot change shape: keep its current picture */ }
    },

    toggleMic() {
        if (!this.inCall) return;
        this.setMic(!this.media.mic);
    },

    toggleCamera() {
        if (!this.inCall) return;
        this.setCam(!this.media.cam);
    },

    // --- Switch camera (front / back) -----------------------------------------

    /** This class's key for the remembered camera choice. */
    cameraChoiceKey() {
        return 'classroom.camera.' + (this.room.id || 'room');
    },

    loadCameraChoice() {
        try {
            const saved = JSON.parse(window.localStorage.getItem(this.cameraChoiceKey()) || 'null');
            if (saved && saved.facing === 'environment') this.camSwitch.facing = 'environment';
            if (saved && typeof saved.deviceId === 'string') this.camSwitch.deviceId = saved.deviceId;
        } catch (e) { /* storage unavailable */ }
    },

    saveCameraChoice() {
        try {
            window.localStorage.setItem(this.cameraChoiceKey(), JSON.stringify({ facing: this.camSwitch.facing, deviceId: this.camSwitch.deviceId }));
        } catch (e) { /* storage unavailable */ }
    },

    /** How many cameras this device has (the switch button shows only with two or more). */
    async countCameras() {
        try {
            if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return;
            const list = await navigator.mediaDevices.enumerateDevices();
            const cams = list.filter((d) => d.kind === 'videoinput');
            // Before the camera is allowed some browsers list one blank camera only: keep a bigger count seen earlier.
            const known = cams.some((d) => d.deviceId);
            this.camSwitch.count = known ? cams.length : Math.max(this.camSwitch.count, cams.length);
        } catch (e) { /* cannot list devices: no switch button */ }
    },

    /**
     * What to ask the browser for when my camera starts: the camera chosen for this
     * class. Phones and tablets ask by side (front / back); computers by device.
     */
    cameraCaptureOptions() {
        const opts = { resolution: this.cameraResolution() };
        if (!this.canHover) opts.facingMode = this.camSwitch.facing;
        else if (this.camSwitch.deviceId) opts.deviceId = this.camSwitch.deviceId; // not exact: a camera unplugged since falls back
        return opts;
    },

    /** My camera track (null when off). */
    myCameraTrack() {
        const room = lk.room;
        const mod = lk.mod;
        if (!room || !mod) return null;
        const pub = room.localParticipant.getTrackPublication(mod.Track.Source.Camera);
        return pub && pub.track ? pub.track : null;
    },

    /**
     * Which way the running camera faces: from the browser when it says so, else
     * from the camera's name ("back", "rear"), else what was asked for. Only the
     * front camera is shown mirrored to me.
     */
    syncCameraFacing() {
        const track = this.myCameraTrack();
        const mst = track && track.mediaStreamTrack;
        if (!mst) return;
        let settings = {};
        try { settings = mst.getSettings ? mst.getSettings() : {}; } catch (e) { settings = {}; }
        let facing = settings.facingMode === 'environment' || settings.facingMode === 'user' ? settings.facingMode : '';
        if (!facing && /back|rear|environment/i.test(mst.label || '')) facing = 'environment';
        if (!facing) facing = this.canHover ? 'user' : this.camSwitch.facing;
        this.camSwitch.facing = facing;
        if (this.canHover && settings.deviceId) this.camSwitch.deviceId = settings.deviceId;
    },

    /** My own camera is shown mirrored (front camera) or as it is (back camera). */
    get mirrorSelf() {
        return this.camSwitch.facing !== 'environment';
    },

    /**
     * Switch camera without leaving the class: front / back on a phone, the next
     * camera on a computer. With my camera off, the other camera is chosen and turned on.
     */
    async switchCamera() {
        if (!this.inCall || this.camSwitch.busy || this.mediaBusy.cam) return;
        if (!this.canUseCam) { this.flash(this.mediaLockedText, 7000); return; }
        const room = lk.room;
        if (!room) return;
        this.camSwitch.busy = true;
        this.mediaError = '';
        try {
            if (!this.canHover) {
                const next = this.camSwitch.facing === 'environment' ? 'user' : 'environment';
                const track = this.media.cam ? this.myCameraTrack() : null;
                this.camSwitch.facing = next;
                this.camSwitch.deviceId = '';
                if (track) await track.restartTrack({ facingMode: next, resolution: this.cameraResolution() });
                else await this.setCam(true);
            } else {
                if (this.devices.cams.length < 2) await this.loadDevices();
                const cams = this.devices.cams;
                if (cams.length < 2) { this.flash('This device has only one camera.', 4000); return; }
                const track = this.media.cam ? this.myCameraTrack() : null;
                let current = this.camSwitch.deviceId;
                try { current = (track && track.mediaStreamTrack.getSettings().deviceId) || current; } catch (e) { /* keep the saved one */ }
                const at = cams.findIndex((c) => c.id === current);
                const next = cams[(at + 1) % cams.length];
                this.camSwitch.deviceId = next.id;
                if (track) await room.switchActiveDevice('videoinput', next.id);
                else await this.setCam(true);
                this.devices.cam = next.id;
            }
            this.syncCameraFacing();
            this.saveCameraChoice();
            // A blurred / image background moves to the new camera by itself (LiveKit restarts the processor).
            this.flash(this.canHover ? 'Camera switched.' : (this.camSwitch.facing === 'environment' ? 'Back camera on.' : 'Front camera on.'), 2500);
        } catch (e) {
            this.mediaError = this.deviceHelp('camera', e);
            this.syncCameraFacing(); // back to what is really running
        } finally {
            this.camSwitch.busy = false;
            this.scheduleRefresh();
        }
    },

    async toggleShare() {
        const room = lk.room;
        if (!room || !this.inCall || this.mediaBusy.screen) return;
        if (!this.media.screen && !this.canShare) {
            this.flash('The host has not allowed participants to share their screen.', 7000);
            return;
        }
        if (!this.media.screen && !this.screenShareSupported) {
            this.flash('This browser cannot share the screen (most phone and tablet browsers cannot). Use a computer or the MHub app on Android.', 8000);
            return;
        }
        this.mediaBusy.screen = true;
        const starting = !this.media.screen;
        try {
            await room.localParticipant.setScreenShareEnabled(starting, {
                audio: true, // tab / system audio where the browser supports it
                selfBrowserSurface: 'exclude',
                surfaceSwitching: 'include',
                systemAudio: 'include',
                contentHint: 'detail',
                // No `resolution`: 1080p is already the default, and on Safari 17
                // setting one makes the capture low-resolution (livekit-client note).
            }, {
                // When bandwidth is short, drop frames — never blur the text.
                degradationPreference: 'maintain-resolution',
            });
            if (starting && room.localParticipant.isScreenShareEnabled && this.mini.supported && !this.mini.active) {
                this.flash('Tip: ⚙ → Mini window keeps the class in view while you present another app or window.', 8000);
            }
        } catch (e) {
            // Closing the browser's "choose what to share" dialog is not an error.
            if (!/NotAllowed|Permission denied by user|AbortError/i.test(String(e && (e.name || e.message)))) {
                this.mediaError = this.deviceHelp('screen', e);
            } else if (!this.canHover) {
                // Some phone browsers offer sharing and then refuse it without showing anything.
                this.flash('Screen sharing did not start. Many phone browsers do not allow it: use a computer or the MHub app on Android.', 8000);
            }
        } finally {
            this.mediaBusy.screen = false;
            this.scheduleRefresh();
        }
    },

    async openDevices() {
        const mod = lk.mod || (await loadLiveKit().catch(() => null));
        if (!mod) return;
        this.devices.open = true;
        await this.loadDevices(mod);
    },

    async loadDevices(mod = lk.mod) {
        if (!mod) return;
        try {
            const [cams, mics, speakers] = await Promise.all([
                mod.Room.getLocalDevices('videoinput', false),
                mod.Room.getLocalDevices('audioinput', false),
                mod.Room.getLocalDevices('audiooutput', false).catch(() => []),
            ]);
            const plain = (list) => list.map((d, i) => ({ id: d.deviceId, label: d.label || ('Device ' + (i + 1)) }));
            this.devices.cams = plain(cams);
            this.devices.mics = plain(mics);
            this.devices.speakers = plain(speakers);
            const room = lk.room;
            if (room) {
                this.devices.cam = room.getActiveDevice('videoinput') || '';
                this.devices.mic = room.getActiveDevice('audioinput') || '';
                this.devices.speaker = room.getActiveDevice('audiooutput') || '';
            }
        } catch (e) {
            this.mediaError = this.deviceHelp('camera', e);
        }
    },

    // --- Camera background ------------------------------------------------
    openBackground() {
        this.devices.open = false;
        this.bgOpen = true;
        this.$nextTick(() => this.attachVideos());
    },

    async setBackground(mode, image = '') {
        if (this.bg.busy || !['none', 'blur', 'image'].includes(mode)) return;
        if (mode === 'image' && !this.bgImages.some((i) => i.url === image)) return;
        this.bg.mode = mode;
        this.bg.image = mode === 'image' ? image : '';
        try {
            window.localStorage.setItem('classroom.background', JSON.stringify({ mode, image: this.bg.image }));
        } catch (e) { /* storage unavailable */ }
        await this.applyBackground();
    },

    /** Put the chosen background on my camera track (no camera yet: done when it starts). */
    async applyBackground() {
        const room = lk.room;
        const mod = lk.mod;
        if (!room || !mod) return;
        const pub = room.localParticipant.getTrackPublication(mod.Track.Source.Camera);
        const track = pub && pub.track;
        if (!track || typeof track.setProcessor !== 'function') return;
        const current = track.getProcessor ? track.getProcessor() : null;
        this.bg.busy = true;
        this.bg.error = '';
        try {
            if (this.bg.mode === 'none') {
                if (current) await track.stopProcessor();
                return;
            }
            const tp = await loadProcessors();
            if (!tp.supportsBackgroundProcessors()) {
                this.bg.error = 'This browser cannot change the camera background. Try a recent Chrome, Edge or Firefox.';
                this.bg.mode = 'none';
                return;
            }
            const options = this.bg.mode === 'blur'
                ? { mode: 'background-blur', blurRadius: 12 }
                : { mode: 'virtual-background', imagePath: this.bg.image };
            if (current && current === lk.bgProcessor && typeof current.switchTo === 'function') {
                await current.switchTo(options);
                return;
            }
            const assets = this.cfg.backgrounds || {};
            // Served from our own site (public/vendor/mediapipe), not a CDN.
            lk.bgProcessor = tp.BackgroundProcessor({
                ...options,
                assetPaths: { tasksVisionFileSet: assets.wasm, modelAssetPath: assets.model },
            });
            await track.setProcessor(lk.bgProcessor);
        } catch (e) {
            this.bg.error = 'The background could not be changed on this device.';
            this.bg.mode = 'none';
            try { if (track.getProcessor && track.getProcessor()) await track.stopProcessor(); } catch (err) { /* already plain */ }
        } finally {
            this.bg.busy = false;
        }
    },

    async switchDevice(kind, id) {
        const room = lk.room;
        if (!room || !id) return;
        try {
            await room.switchActiveDevice(kind, id);
            // A camera picked in Settings is remembered for this class too.
            if (kind === 'videoinput') { this.camSwitch.deviceId = id; this.syncCameraFacing(); this.saveCameraChoice(); }
            if (kind === 'audioinput') this.recAttachAudio(); // the new microphone into a recording in progress
            // The loud speaker plays through its own output: move it along.
            if (kind === 'audiooutput' && lk.loud && typeof lk.loud.ctx.setSinkId === 'function') lk.loud.ctx.setSinkId(id).catch(() => {});
        } catch (e) {
            this.mediaError = this.deviceHelp(kind === 'videoinput' ? 'camera' : 'microphone', e);
        }
    },

    async onDevicesChanged() {
        const before = { cams: this.devices.cams.length, mics: this.devices.mics.length };
        await this.loadDevices();
        this.countCameras();
        if (this.devices.mics.length < before.mics || this.devices.cams.length < before.cams) {
            this.flash('A camera or microphone was disconnected. Check Settings if your audio or video stopped.', 8000);
        }
    },

    // --- Presence & leave ----------------------------------------------------
    startPresence() {
        this.stopPresence();
        this.sendPresence();
        this.presenceTimer = setInterval(() => this.sendPresence(), this.cfg.presenceMs || 15000);
    },

    stopPresence() {
        clearInterval(this.presenceTimer);
        this.presenceTimer = null;
    },

    async sendPresence() {
        try {
            const response = await fetch(this.urls.presence, {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({}),
            });
            if (!response.ok) return;
            const data = await response.json();
            if (data.removed) {
                this.enterRemoved();
            } else if (data.status && data.status !== 'live') {
                this.room.status = data.status;
                this.syncState();
            }
        } catch (e) {
            // The feed poll reports connection problems.
        }
    },

    /** POST leave; with beacon=true use sendBeacon (page is going away). */
    sendLeave(beacon) {
        const form = new FormData();
        form.append('_token', csrfToken());

        if (beacon && navigator.sendBeacon) {
            navigator.sendBeacon(this.urls.leave, form);
            return;
        }

        fetch(this.urls.leave, {
            method: 'POST',
            body: form,
            credentials: 'same-origin',
            keepalive: true,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).catch(() => {});
    },

    onPageHide() {
        if (['in_call', 'joining', 'reconnecting'].includes(this.state)) {
            this.sendLeave(true);
        }
        clearTimeout(this.rejoinTimer);
        this.disconnect(true);
        this.stopPresence();
    },

    leaveCall() {
        // A running browser recording is stopped and uploaded (the page stays open).
        this.stopBrowserRecording();
        clearTimeout(this.rejoinTimer);
        this.disconnect(true);
        this.stopPresence();
        this.sendLeave(false);
        if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
        this.state = this.room.status === 'live' ? 'prejoin' : 'ended';
        this.hasLeft = this.state === 'prejoin';
    },

    // --- Host: start / end ---------------------------------------------
    async post(url, body = {}) {
        const response = await fetch(url, {
            method: 'POST',
            headers: jsonHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify(body),
        });
        const data = await readJson(response);

        return { ok: response.ok, status: response.status, data };
    },

    async startSession() {
        if (!this.isManager || !this.urls.studio || this.busy.start) return;
        this.busy.start = true;
        try {
            const { ok, data } = await this.post(this.urls.studio.start);
            if (!ok) {
                this.flash(errorMessage(data, 'The session could not be started.'), 7000);
                return;
            }
            this.room.status = 'live';
            this.room.started_at = this.room.started_at || new Date().toISOString();
            this.hasLeft = false;
            this.state = 'prejoin';
            this.pollNow();
            await this.join();
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
        } finally {
            this.busy.start = false;
        }
    },

    askEnd() {
        this.openConfirm('end', 'End the class for everyone?',
            'Everyone will be disconnected and the class will be marked as completed. Attendance is saved.', 'End class');
    },

    async endSession() {
        if (!this.isManager || !this.urls.studio || this.busy.end) return;
        this.stopBrowserRecording();
        this.busy.end = true;
        try {
            const { ok, data } = await this.post(this.urls.studio.end);
            if (!ok) {
                this.flash(errorMessage(data, 'The session could not be ended.'), 7000);
                return;
            }
            this.room.status = 'completed';
            this.disconnect(true);
            this.stopPresence();
            this.state = 'ended';
            this.pollNow();
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
        } finally {
            this.busy.end = false;
        }
    },

    // --- Host: moderation (Laravel decides, the SFU executes) -----------------
    async moderate(key, url, body, success) {
        if (!this.isManager || !url || this.busy.mod) return null;
        this.busy.mod = key;
        try {
            const { ok, data } = await this.post(url, body);
            if (!ok) {
                this.flash(errorMessage(data, 'That action could not be completed.'), 7000);
                return null;
            }
            if (success) this.flash(typeof success === 'function' ? success(data) : success);
            this.nudge('rights');
            this.pollNow();
            return data || {};
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
            return null;
        } finally {
            this.busy.mod = null;
        }
    },

    async toggleLock() {
        const data = await this.moderate('lock', this.urls.studio && this.urls.studio.lock, { locked: !this.room.is_locked },
            (d) => d.message || '');
        if (data) this.room.is_locked = !!data.is_locked;
    },

    async setRoomMedia(key, value) {
        const data = await this.moderate('media-' + key, this.urls.studio && this.urls.studio.media, { [key]: !!value },
            'Participant settings updated.');
        if (data) {
            this.room.allow_participant_media = !!data.allow_participant_media;
            this.room.allow_screen_share = !!data.allow_screen_share;
        }
    },

    muteEveryone(kind) {
        return this.moderate('mute-all', this.urls.studio && this.urls.studio.muteAll, { kind }, (d) => d.message || 'Done.');
    },

    muteParticipant(p, kind) {
        const url = this.urls.studio && this.urls.studio.mute.replace('__ID__', p.user_id);
        return this.moderate('mute-' + p.user_id, url, { kind }, p.name + ' was muted.');
    },

    setParticipantRight(p, key, value) {
        const url = this.urls.studio && this.urls.studio.permissions.replace('__ID__', p.user_id);
        return this.moderate('rights-' + p.user_id, url, { [key]: value }, 'Updated what ' + p.name + ' may use.');
    },

    /** Back to the room-wide switches (null = no personal override). */
    resetParticipantRights(p) {
        const url = this.urls.studio && this.urls.studio.permissions.replace('__ID__', p.user_id);
        return this.moderate('rights-' + p.user_id, url, { audio: null, video: null, screen: null },
            p.name + ' now follows the room settings.');
    },

    get showTimeLeft() {
        return this.room.status === 'live' && this.remaining !== null && this.remaining <= 600;
    },

    get timeLeftLabel() {
        return this.clock(Math.max(0, this.remaining || 0));
    },

    async extendClass(minutes = 15) {
        const data = await this.moderate('extend', this.urls.studio && this.urls.studio.extend, { minutes }, (d) => d.message || '');
        if (data && data.ends_at) {
            this.room.ends_at = data.ends_at;
            this.room.duration_minutes = data.duration_minutes;
            this.endWarned = false;
            this.tick();
        }
    },

    setRecQuality(key) {
        if (!REC_PRESETS[key] || this.rec.active) return;
        this.recQuality = key;
        try { window.localStorage.setItem('classroom.recQuality', key); } catch (e) { /* ignore */ }
    },

    // --- Recording ---------------------------------------------------------------
    /**
     * The Record button: server recording (LiveKit Egress) when the platform
     * has it, otherwise the host's browser records the class tab.
     */
    toggleRecord() {
        if (!this.isManager || !this.inCall) return;
        if (this.provider.supportsRecording) return this.toggleRecording();
        if (this.rec.active) return this.stopBrowserRecording();

        return this.startBrowserRecording();
    },

    get recordLabel() {
        if (this.rec.uploading) return 'Saving recording… ' + this.rec.progress + '%';
        if (this.rec.active) return 'Stop recording (' + this.rec.elapsed + ' · ' + formatBytes(this.rec.bytes) + ')';
        if (this.provider.supportsRecording && this.room.is_recording) return 'Stop recording';

        return 'Record the class';
    },

    get browserRecordingSupported() {
        return !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia && typeof window.MediaRecorder !== 'undefined');
    },

    async startBrowserRecording() {
        if (this.rec.active || this.rec.starting || this.rec.uploading) return;
        if (!this.browserRecordingSupported) {
            this.flash('This browser cannot record. Use Chrome or Edge on a computer.', 8000);
            return;
        }

        this.rec.starting = true;
        this.rec.error = '';
        let display;
        try {
            // "This tab" is offered first. Only the picture is taken from the screen: the sound
            // is everyone's audio straight from the call (see recAttachAudio), so it does not
            // depend on ticking "Also share tab audio" and is never recorded twice.
            const preset = REC_PRESETS[this.recQuality] || REC_PRESETS.standard;
            display = await navigator.mediaDevices.getDisplayMedia({
                // Captured at the preset size: the recording is compressed as it is made.
                video: { frameRate: { max: preset.fps }, width: { max: preset.width }, height: { max: preset.height } },
                audio: false,
                preferCurrentTab: true,
                selfBrowserSurface: 'include',
                surfaceSwitching: 'exclude',
            });
        } catch (e) {
            this.rec.starting = false;
            if (!/NotAllowed|AbortError/i.test(String(e && (e.name || e.message)))) {
                this.flash('Recording could not start: ' + ((e && e.message) || 'the screen could not be captured.'), 8000);
            }
            return;
        }

        // Mix everyone's voices (mine and every participant's) into one audio track.
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const dest = ctx.createMediaStreamDestination();
        if (ctx.state === 'suspended') ctx.resume().catch(() => {}); // a paused mixer records silence
        Object.assign(recorder, { display, ctx, dest, chunks: [], mics: new WeakSet() });
        this.recAttachAudio();

        const stream = new MediaStream([...display.getVideoTracks(), ...dest.stream.getAudioTracks()]);
        const mimeType = ['video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm']
            .find((t) => window.MediaRecorder.isTypeSupported(t)) || '';

        const preset = REC_PRESETS[this.recQuality] || REC_PRESETS.standard;
        try {
            recorder.mr = new window.MediaRecorder(stream, { mimeType, videoBitsPerSecond: preset.video, audioBitsPerSecond: preset.audio });
        } catch (e) {
            this.cleanupRecorder();
            this.rec.starting = false;
            this.flash('This browser cannot record this kind of video. Use Chrome or Edge.', 8000);
            return;
        }

        recorder.mr.ondataavailable = (e) => {
            if (e.data && e.data.size) {
                recorder.chunks.push(e.data);
                this.rec.bytes += e.data.size;
            }
        };
        recorder.mr.onstop = () => this.onRecorderStopped();
        // The browser's own "Stop sharing" button ends the recording too.
        display.getVideoTracks().forEach((t) => { t.onended = () => this.stopBrowserRecording(); });
        recorder.mr.start(5000);

        this.rec.active = true;
        this.rec.starting = false;
        this.rec.bytes = 0;
        this.rec.startedAt = Date.now();
        this.rec.elapsed = '00:00';
        if (this.rec.downloadUrl) URL.revokeObjectURL(this.rec.downloadUrl);
        this.rec.downloadUrl = '';

        this.flash('Recording started with everyone’s voices. Everyone in the class can see that it is being recorded.');

        this.room.is_recording = true;
        await this.post(this.urls.studio.recordingBrowser, { recording: true }).catch(() => {});
        this.nudge('feed');
    },

    /**
     * Add every voice to the recording mix: my microphone, everyone else's
     * microphone and any screen-share sound — also the ones that start later
     * (someone joins, unmutes for the first time or switches microphone).
     */
    recAttachAudio() {
        const room = lk.room;
        const mod = lk.mod;
        if (!room || !mod || !recorder.ctx || !recorder.dest) return;

        const add = (pub) => {
            const track = pub && pub.track && pub.track.mediaStreamTrack;
            if (!track || track.kind !== 'audio' || track.readyState === 'ended' || recorder.mics.has(track)) return;
            recorder.mics.add(track);
            try {
                recorder.ctx.createMediaStreamSource(new MediaStream([track])).connect(recorder.dest);
            } catch (e) { /* this track cannot be mixed; the others still are */ }
        };

        room.localParticipant.audioTrackPublications.forEach(add);
        room.remoteParticipants.forEach((p) => p.audioTrackPublications.forEach(add));
    },

    stopBrowserRecording() {
        if (!this.rec.active) return;
        this.rec.active = false;
        if (recorder.mr && recorder.mr.state !== 'inactive') recorder.mr.stop(); // → onRecorderStopped
        else this.onRecorderStopped();
    },

    async onRecorderStopped() {
        const chunks = recorder.chunks;
        const seconds = Math.max(1, Math.round((Date.now() - this.rec.startedAt) / 1000));
        this.cleanupRecorder();
        this.room.is_recording = false;
        this.post(this.urls.studio.recordingBrowser, { recording: false }).catch(() => {});
        this.nudge('feed');

        if (!chunks.length) {
            this.flash('The recording was empty and was not saved.');
            return;
        }

        const blob = new Blob(chunks, { type: 'video/webm' });
        const stamp = new Date().toISOString().slice(0, 16).replace(/[:T]/g, '-');
        this.rec.fileName = (String(this.room.title || 'class').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'class')
            + '-' + stamp + '.webm';
        // Kept until the upload succeeds, so nothing is lost if it fails.
        this.rec.downloadUrl = URL.createObjectURL(blob);
        this.rec.seconds = seconds;
        await this.uploadRecording(blob, seconds);
    },

    /** Upload failed: try again from the copy kept in the browser. */
    async retryRecordingUpload() {
        if (!this.rec.downloadUrl || this.rec.uploading) return;
        const blob = await (await fetch(this.rec.downloadUrl)).blob();
        await this.uploadRecording(blob, this.rec.seconds || 0);
    },

    dismissRecordingError() {
        if (this.rec.downloadUrl) URL.revokeObjectURL(this.rec.downloadUrl);
        this.rec.downloadUrl = '';
        this.rec.error = '';
    },

    cleanupRecorder() {
        if (recorder.display) recorder.display.getTracks().forEach((t) => { t.onended = null; t.stop(); });
        if (recorder.ctx) recorder.ctx.close().catch(() => {});
        Object.assign(recorder, { mr: null, chunks: [], display: null, ctx: null, dest: null, mics: new WeakSet() });
    },

    /** Chunked upload (same endpoints as the studio uploader), then saved as a room recording. */
    async uploadRecording(blob, seconds) {
        const s = this.urls.studio;
        this.rec.uploading = true;
        this.rec.progress = 0;
        this.rec.error = '';
        let token = null;

        try {
            const init = await this.post(s.uploadInit, { purpose: 'recording', filename: this.rec.fileName, size: blob.size });
            if (!init.ok || !init.data || !init.data.token) throw new Error(errorMessage(init.data, 'The upload could not start.'));
            token = init.data.token;
            const size = Math.max(256 * 1024, Number(init.data.chunk_bytes) || 5 * 1024 * 1024);

            for (let index = 0, offset = 0; offset < blob.size; index += 1, offset += size) {
                const part = blob.slice(offset, Math.min(offset + size, blob.size));
                let sent = false;
                for (let attempt = 0; attempt < 3 && !sent; attempt += 1) {
                    const form = new FormData();
                    form.append('index', String(index));
                    form.append('chunk', part, 'chunk.bin');
                    try {
                        const res = await fetch(s.uploadChunk.replace('__TOKEN__', token), {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin',
                            body: form,
                        });
                        sent = res.ok;
                        if (!sent && res.status === 422) throw new Error(errorMessage(await readJson(res), 'A part of the recording was refused.'));
                    } catch (e) {
                        if (attempt === 2) throw e;
                    }
                    if (!sent) await new Promise((r) => setTimeout(r, 1000 * (attempt + 1)));
                }
                if (!sent) throw new Error('The recording could not be uploaded. Check your connection.');
                this.rec.progress = Math.min(99, Math.round(((offset + part.size) / blob.size) * 100));
            }

            const done = await this.post(s.uploadComplete.replace('__TOKEN__', token), {});
            if (!done.ok) throw new Error(errorMessage(done.data, 'The recording could not be finished.'));

            const saved = await this.post(s.recordingStore, { upload_token: token, duration_seconds: seconds, is_shared: false });
            if (!saved.ok) throw new Error(errorMessage(saved.data, 'The recording could not be saved.'));

            this.rec.progress = 100;
            URL.revokeObjectURL(this.rec.downloadUrl);
            this.rec.downloadUrl = '';
            this.flash('Recording saved. Find it in Studio → your room → Recordings (share it with learners from there).', 10000);
        } catch (e) {
            if (token) {
                fetch(s.uploadAbort.replace('__TOKEN__', token), { method: 'DELETE', headers: jsonHeaders(), credentials: 'same-origin' }).catch(() => {});
            }
            this.rec.error = (e && e.message) || 'The recording could not be saved.';
        } finally {
            this.rec.uploading = false;
        }
    },

    async toggleRecording() {
        if (!this.isManager || !this.provider.supportsRecording || this.recordingBusy) return;
        this.recordingBusy = true;
        const url = this.room.is_recording ? this.urls.studio.recordingStop : this.urls.studio.recordingStart;
        const data = await this.moderate('recording', url, {}, (d) => d.message || '');
        if (data) this.room.is_recording = !!data.is_recording;
        this.recordingBusy = false;
    },

    // --- Materials -------------------------------------------------------
    async uploadMaterial(event) {
        const input = event.target.querySelector('input[type=file]');
        const file = input && input.files && input.files[0];
        this.upload.error = '';
        if (!file || !this.urls.studio || this.busy.upload) return;

        const maxBytes = (this.cfg.maxMaterialMb || 50) * 1024 * 1024;
        if (file.size > maxBytes) {
            this.upload.error = 'Files can be at most ' + (this.cfg.maxMaterialMb || 50) + ' MB.';
            return;
        }

        const form = new FormData();
        form.append('file', file);
        if (this.upload.title.trim()) form.append('title', this.upload.title.trim());

        this.busy.upload = true;
        try {
            const response = await fetch(this.urls.studio.materials, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: form,
            });
            const data = await readJson(response);
            if (!response.ok) {
                this.upload.error = errorMessage(data, 'The file could not be uploaded.');
                return;
            }
            if (data && data.material) this.materials = [data.material, ...this.materials.filter((m) => m.id !== data.material.id)];
            this.upload.title = '';
            input.value = '';
            this.flash('File shared with the class.');
            this.nudge('feed');
        } catch (e) {
            this.upload.error = 'Could not reach the server. Try again.';
        } finally {
            this.busy.upload = false;
        }
    },

    async deleteMaterial(material) {
        if (!this.urls.studio || !material) return;
        try {
            const response = await fetch(this.urls.studio.materialDestroy.replace('__ID__', material.id), {
                method: 'DELETE',
                headers: jsonHeaders(),
                credentials: 'same-origin',
            });
            if (!response.ok) {
                this.flash(errorMessage(await readJson(response), 'The file could not be removed.'));
                return;
            }
            this.materials = this.materials.filter((m) => m.id !== material.id);
            this.nudge('feed');
        } catch (e) {
            this.flash('Could not reach the server. Try again.');
        }
    },

    // --- Messages ------------------------------------------------------
    async send(kind) {
        const draftKey = kind === 'question' ? 'question' : 'chat';
        const body = (this.drafts[draftKey] || '').trim();
        this.composerError[draftKey] = '';
        if (!body || this.sending[draftKey]) return;

        const max = this.cfg.maxMessageLength || 2000;
        if (body.length > max) {
            this.composerError[draftKey] = 'Messages may not be longer than ' + max + ' characters.';
            return;
        }

        const announce = draftKey === 'chat' && this.announceMode && this.isManager && this.urls.studio;
        this.sending[draftKey] = true;
        const reply = draftKey === 'chat' && !announce ? this.replyingTo : null;

        try {
            const response = await fetch(announce ? this.urls.studio.announce : this.urls.messages.store, {
                method: 'POST',
                headers: jsonHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(announce ? { body } : { type: draftKey, body, reply_to_id: reply ? reply.id : null }),
            });
            const data = await readJson(response);

            if (!response.ok) {
                this.composerError[draftKey] = response.status === 429
                    ? 'You are sending messages too quickly. Wait a moment.'
                    : errorMessage(data, 'Your message could not be sent.');
                return;
            }

            this.drafts[draftKey] = '';
            if (reply && this.replyingTo && this.replyingTo.id === reply.id) this.replyingTo = null;
            if (data && data.id && data.type) {
                this.upsertMessage(data, false);
            } else if (data && data.message && data.message.id) {
                this.upsertMessage(data.message, false);
            }
            if (announce) this.announceMode = false;
            this.nudge('feed'); // everyone else fetches it right away
            this.pollNow();
            this.$nextTick(() => this.scrollToBottom(true));
        } catch (e) {
            this.composerError[draftKey] = 'Could not reach the server. Check your connection and try again.';
        } finally {
            this.sending[draftKey] = false;
        }
    },

    onComposerKey(e, kind) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            this.send(kind);
        }
    },

    async answer(message) {
        if (!message.can_answer || this.busy.message) return;
        this.busy.message = message.id;
        try {
            const { ok, data } = await this.post(this.urls.messages.answer.replace('__ID__', message.id));
            if (!ok) {
                this.flash(errorMessage(data, 'The question could not be updated.'));
                return;
            }
            if (data && data.id) this.upsertMessage(data, false);
            this.nudge('feed');
        } catch (e) {
            this.flash('Could not reach the server. Try again.');
        } finally {
            this.busy.message = null;
        }
    },

    // Copies a chat message or question to the clipboard (falls back to a hidden textarea on older phones).
    async copyMessage(message) {
        if (!message || message.is_deleted || !message.body) return;
        let ok = false;
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(message.body);
                ok = true;
            }
        } catch (e) { /* try the fallback below */ }
        if (!ok) {
            const area = document.createElement('textarea');
            area.value = message.body;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            area.remove();
        }
        if (!ok) {
            this.flash('The message could not be copied. Select the text and copy it by hand.');
            return;
        }
        this.copiedId = message.id;
        clearTimeout(this._copiedTimer);
        this._copiedTimer = setTimeout(() => { if (this.copiedId === message.id) this.copiedId = null; }, 1500);
    },

    askDelete(message) {
        this.openConfirm('delete', 'Delete this message?',
            'It will be replaced with “Message removed” for everyone in the class.', 'Delete', message);
    },

    async deleteMessage(message) {
        if (!message || !message.can_delete || this.busy.message) return;
        this.busy.message = message.id;
        try {
            const response = await fetch(this.urls.messages.destroy.replace('__ID__', message.id), {
                method: 'DELETE',
                headers: jsonHeaders(),
                credentials: 'same-origin',
            });
            const data = await readJson(response);
            if (!response.ok) {
                this.flash(errorMessage(data, 'The message could not be deleted.'));
                return;
            }
            if (data && data.id) this.upsertMessage(data, false);
            this.nudge('feed');
        } catch (e) {
            this.flash('Could not reach the server. Try again.');
        } finally {
            this.busy.message = null;
        }
    },

    // --- People ----------------------------------------------------------
    /** Rights and removal: participants only (hosts and room managers keep full control). */
    canModerate(p) {
        return this.canMute(p) && p.role !== 'host';
    },

    /** Server-side mute of someone's mic / camera / screen: anyone but yourself, co-hosts included. */
    canMute(p) {
        return this.isManager && !!this.urls.studio && !p.is_me && this.room.status === 'live';
    },

    askRemove(p) {
        this.openConfirm('remove', 'Remove ' + p.name + ' from the class?',
            'They will be disconnected and cannot rejoin this session. They can still watch shared recordings later.', 'Remove', p);
    },

    async removeParticipant(p) {
        if (!this.canModerate(p) || this.busy.remove) return;
        this.busy.remove = p.user_id;
        try {
            const { ok, data } = await this.post(this.urls.studio.remove.replace('__ID__', p.user_id));
            if (!ok) {
                this.flash(errorMessage(data, 'The participant could not be removed.'), 7000);
                return;
            }
            this.participants = this.participants.filter((x) => x.user_id !== p.user_id);
            this.flash(p.name + ' was removed from the class.');
            this.pollNow();
        } catch (e) {
            this.flash('Could not reach the server. Try again.', 7000);
        } finally {
            this.busy.remove = null;
        }
    },

    pinParticipant(p) {
        const tile = this.tiles.find((t) => t.identity === p.identity && t.source === 'camera');
        if (tile) this.pin(tile);
        else this.flash(p.name + ' is not connected to the video yet.');
    },

    // --- Confirm dialog --------------------------------------------------
    openConfirm(kind, title, body, confirmLabel, payload = null) {
        this.confirm = { open: true, kind, title, body, confirmLabel, payload };
        this.$nextTick(() => this.$refs.confirmCancel && this.$refs.confirmCancel.focus());
    },

    closeConfirm() {
        this.confirm.open = false;
    },

    runConfirm() {
        const { kind, payload } = this.confirm;
        this.confirm.open = false;
        if (kind === 'end') this.endSession();
        else if (kind === 'delete') this.deleteMessage(payload);
        else if (kind === 'remove') this.removeParticipant(payload);
        else if (kind === 'material') this.deleteMaterial(payload);
        else if (kind === 'clear-board') this.setBoard({ clear: true });
    },
};
};
