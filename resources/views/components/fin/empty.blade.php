@props(['title' => 'Nothing here yet', 'icon' => 'document'])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center']) }}>
    <span class="flex h-12 w-12 items-center justify-center rounded-full bg-gray-100 text-gray-400">
        <x-fin.icon :name="$icon" class="h-6 w-6" />
    </span>
    <p class="mt-3 text-sm font-semibold text-gray-900">{{ $title }}</p>
    @if (trim($slot))
        <div class="mt-1 max-w-sm text-sm text-gray-500">{{ $slot }}</div>
    @endif
    @isset($action)
        <div class="mt-4">{{ $action }}</div>
    @endisset
</div>
