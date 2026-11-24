@props(['variant' => 'primary', 'href' => null, 'icon' => null, 'size' => 'md', 'type' => 'submit'])
@php
    $v = [
        'primary' => 'bg-indigo-600 text-white hover:bg-indigo-700 focus-visible:outline-indigo-600',
        'secondary' => 'bg-white text-gray-700 ring-1 ring-inset ring-gray-300 hover:bg-gray-50',
        'danger' => 'bg-red-600 text-white hover:bg-red-700',
        'success' => 'bg-emerald-600 text-white hover:bg-emerald-700',
        'ghost' => 'text-gray-600 hover:bg-gray-100',
        'soft' => 'bg-indigo-50 text-indigo-700 hover:bg-indigo-100',
    ][$variant] ?? '';
    $s = $size === 'sm' ? 'px-2.5 py-1.5 text-xs gap-1' : 'px-3.5 py-2 text-sm gap-1.5';
    $cls = "inline-flex items-center justify-center rounded-lg font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-50 $s $v";
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $cls]) }}>@if ($icon)<x-fin.icon :name="$icon" class="{{ $size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4' }}" />@endif{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $cls]) }}>@if ($icon)<x-fin.icon :name="$icon" class="{{ $size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4' }}" />@endif{{ $slot }}</button>
@endif
