@props(['title', 'subtitle' => null, 'no' => null])
<div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
        @if ($no)
            <p class="text-xs font-semibold uppercase tracking-wider text-indigo-600">Module {{ $no }}</p>
        @endif
        <h1 class="mt-0.5 text-2xl font-bold tracking-tight text-gray-900">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-sm text-gray-500">{{ $subtitle }}</p>
        @endif
    </div>
    @if (trim($slot))
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
