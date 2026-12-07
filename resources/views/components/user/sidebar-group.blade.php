@props(['label', 'open' => false, 'badge' => null])

{{-- A collapsible group of sidebar links. Opens by itself when one of its pages is the current page. --}}
<div x-data="{ open: @js((bool) $open) }">
    <button type="button" @click="open = !open" :aria-expanded="open.toString()"
        class="group flex w-full items-center gap-x-3 rounded-lg px-3 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800 hover:text-white">
        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            {{ $icon }}
        </svg>
        <span class="flex-1 text-left">{{ $label }}</span>
        @if ($badge && $badge > 0)
            <span x-show="!open" class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-indigo-600 px-1.5 text-xs font-semibold text-white">{{ $badge > 99 ? '99+' : $badge }}</span>
        @endif
        <svg class="h-4 w-4 shrink-0 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
        </svg>
    </button>
    <div x-show="open" x-cloak x-transition class="mt-1 ml-6 space-y-1">
        {{ $slot }}
    </div>
</div>
