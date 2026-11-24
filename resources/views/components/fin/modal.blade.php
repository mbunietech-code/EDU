@props(['name', 'title', 'width' => 'max-w-lg', 'show' => false])
{{-- Open with: $dispatch('open-modal', 'name') --}}
<div x-data="{ open: @js((bool) $show) }"
     x-on:open-modal.window="if ($event.detail === '{{ $name }}') open = true"
     x-on:close-modal.window="if ($event.detail === '{{ $name }}') open = false"
     x-on:keydown.escape.window="open = false"
     x-show="open" x-cloak class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true" aria-label="{{ $title }}">
    <div class="fixed inset-0 bg-gray-900/50" @click="open = false"></div>
    <div class="relative flex min-h-full items-end justify-center p-0 sm:items-center sm:p-4">
        <div x-show="open" x-transition class="relative w-full {{ $width }} rounded-t-2xl bg-white sm:rounded-2xl">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">{{ $title }}</h3>
                <button type="button" @click="open = false" class="rounded-md p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600" aria-label="Close">
                    <x-fin.icon name="x" class="h-5 w-5" />
                </button>
            </div>
            <div class="max-h-[80vh] overflow-y-auto px-5 py-5">{{ $slot }}</div>
        </div>
    </div>
</div>
