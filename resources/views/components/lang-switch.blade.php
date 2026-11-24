@props(['action'])
{{-- Language switch for the top bar: Tanzania flag = Kiswahili, UK flag = English. One choice for Finance, HR and Digital Marketing. --}}
@php $sw = app()->getLocale() === 'sw'; @endphp
<form method="POST" action="{{ $action }}" class="flex items-center gap-1 px-1" role="group" aria-label="Language">
    @csrf
    <button type="submit" name="locale" value="en" title="English" aria-label="English" aria-pressed="{{ $sw ? 'false' : 'true' }}"
            class="rounded-md p-0.5 {{ $sw ? 'opacity-60 hover:opacity-100' : 'ring-2 ring-gray-900' }}">
        <svg viewBox="0 0 60 40" class="block h-4 w-6 rounded-sm" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <rect width="60" height="40" fill="#012169"/>
            <path d="M0,0 L60,40 M60,0 L0,40" stroke="#ffffff" stroke-width="8"/>
            <path d="M0,0 L60,40 M60,0 L0,40" stroke="#c8102e" stroke-width="3"/>
            <path d="M30,0 V40 M0,20 H60" stroke="#ffffff" stroke-width="13"/>
            <path d="M30,0 V40 M0,20 H60" stroke="#c8102e" stroke-width="8"/>
        </svg>
    </button>
    <button type="submit" name="locale" value="sw" title="Kiswahili" aria-label="Kiswahili" aria-pressed="{{ $sw ? 'true' : 'false' }}"
            class="rounded-md p-0.5 {{ $sw ? 'ring-2 ring-gray-900' : 'opacity-60 hover:opacity-100' }}">
        <svg viewBox="0 0 30 20" class="block h-4 w-6 rounded-sm" aria-hidden="true">
            <rect width="30" height="20" fill="#1eb53a"/>
            <polygon points="0,20 30,0 30,20" fill="#00a3dd"/>
            <line x1="0" y1="20" x2="30" y2="0" stroke="#fcd116" stroke-width="7"/>
            <line x1="0" y1="20" x2="30" y2="0" stroke="#000000" stroke-width="4.4"/>
        </svg>
    </button>
</form>
