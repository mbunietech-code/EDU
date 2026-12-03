@props(['action'])
{{-- Language menu for the top bar: shows the current country flag; clicking it lists every language to choose from. --}}
@php
    $locale = in_array(app()->getLocale(), ['sw', 'zh'], true) ? app()->getLocale() : 'en';
    $languages = ['en' => 'English', 'sw' => 'Kiswahili', 'zh' => '中文'];
@endphp
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open ? 'true' : 'false'"
            aria-haspopup="true" aria-label="Language" title="Language"
            class="flex items-center gap-1 rounded-md p-1 text-gray-500 transition hover:bg-gray-100 hover:text-gray-900">
        <x-flag :code="$locale" />
        <svg class="h-3 w-3" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
        </svg>
    </button>

    <template x-if="open">
        <div class="absolute right-0 z-50 mt-2 w-44 overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
            <form method="POST" action="{{ $action }}">
                @csrf
                @foreach ($languages as $code => $label)
                    <button type="submit" name="locale" value="{{ $code }}"
                            class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm {{ $code === $locale ? 'bg-gray-50 font-semibold text-gray-900' : 'text-gray-700 hover:bg-gray-50' }}">
                        <x-flag :code="$code" />
                        <span class="flex-1">{{ $label }}</span>
                        @if ($code === $locale)
                            <svg class="h-4 w-4 text-green-600" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                            </svg>
                        @endif
                    </button>
                @endforeach
            </form>
        </div>
    </template>
</div>
