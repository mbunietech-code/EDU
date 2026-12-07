@props(['route', 'label', 'active' => false, 'badge' => null])

<a href="{{ $route }}" @if ($active) aria-current="page" @endif {{ $attributes->merge(['class' => 'flex items-center gap-x-3 rounded-lg px-3 py-2 text-left text-sm font-medium '.($active ? 'bg-gray-800 text-white' : 'text-gray-300 hover:bg-gray-800 hover:text-white')]) }}>
    <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $active ? 'bg-indigo-400' : 'bg-gray-400' }}"></span>
    <span class="flex-1 text-left">{{ $label }}</span>
    @if ($badge && $badge > 0)
        <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1.5 text-xs font-semibold text-white">{{ $badge > 99 ? '99+' : $badge }}</span>
    @endif
</a>
