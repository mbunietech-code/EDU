@props(['label', 'value', 'hint' => null, 'tone' => 'default', 'href' => null])
@php
    $tones = [
        'default' => 'text-gray-900',
        'good' => 'text-emerald-700',
        'bad' => 'text-red-700',
        'warn' => 'text-amber-700',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'block rounded-xl border border-gray-200 bg-white p-5'.($href ? ' hover:border-indigo-300' : '')]) }}>
    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $label }}</p>
    <p class="mt-2 truncate text-2xl font-bold tabular-nums {{ $tones[$tone] ?? $tones['default'] }}" title="{{ strip_tags($value) }}">{!! $value !!}</p>
    @if ($hint)
        <p class="mt-1 truncate text-xs text-gray-500">{{ $hint }}</p>
    @endif
</{{ $tag }}>
