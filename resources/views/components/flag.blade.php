@props(['code' => 'en'])
{{-- Small country flag used by the language menu. en = United Kingdom, sw = Tanzania, zh = China. --}}
@if ($code === 'sw')
    <svg viewBox="0 0 30 20" {{ $attributes->merge(['class' => 'block h-4 w-6 rounded-sm']) }} aria-hidden="true">
        <rect width="30" height="20" fill="#1eb53a"/>
        <polygon points="0,20 30,0 30,20" fill="#00a3dd"/>
        <line x1="0" y1="20" x2="30" y2="0" stroke="#fcd116" stroke-width="7"/>
        <line x1="0" y1="20" x2="30" y2="0" stroke="#000000" stroke-width="4.4"/>
    </svg>
@elseif ($code === 'zh')
    <svg viewBox="0 0 30 20" {{ $attributes->merge(['class' => 'block h-4 w-6 rounded-sm']) }} aria-hidden="true">
        <rect width="30" height="20" fill="#de2910"/>
        <path fill="#ffde00" d="M0-10L2.35-3.24 9.51-3.09 3.8 1.24 5.88 8.09 0 4-5.88 8.09-3.8 1.24-9.51-3.09-2.35-3.24Z" transform="translate(5 5) scale(0.42)"/>
        <path fill="#ffde00" d="M0-10L2.35-3.24 9.51-3.09 3.8 1.24 5.88 8.09 0 4-5.88 8.09-3.8 1.24-9.51-3.09-2.35-3.24Z" transform="translate(10 2) scale(0.14)"/>
        <path fill="#ffde00" d="M0-10L2.35-3.24 9.51-3.09 3.8 1.24 5.88 8.09 0 4-5.88 8.09-3.8 1.24-9.51-3.09-2.35-3.24Z" transform="translate(12 4) scale(0.14)"/>
        <path fill="#ffde00" d="M0-10L2.35-3.24 9.51-3.09 3.8 1.24 5.88 8.09 0 4-5.88 8.09-3.8 1.24-9.51-3.09-2.35-3.24Z" transform="translate(12 7) scale(0.14)"/>
        <path fill="#ffde00" d="M0-10L2.35-3.24 9.51-3.09 3.8 1.24 5.88 8.09 0 4-5.88 8.09-3.8 1.24-9.51-3.09-2.35-3.24Z" transform="translate(10 9) scale(0.14)"/>
    </svg>
@else
    <svg viewBox="0 0 60 40" {{ $attributes->merge(['class' => 'block h-4 w-6 rounded-sm']) }} preserveAspectRatio="xMidYMid slice" aria-hidden="true">
        <rect width="60" height="40" fill="#012169"/>
        <path d="M0,0 L60,40 M60,0 L0,40" stroke="#ffffff" stroke-width="8"/>
        <path d="M0,0 L60,40 M60,0 L0,40" stroke="#c8102e" stroke-width="3"/>
        <path d="M30,0 V40 M0,20 H60" stroke="#ffffff" stroke-width="13"/>
        <path d="M30,0 V40 M0,20 H60" stroke="#c8102e" stroke-width="8"/>
    </svg>
@endif
