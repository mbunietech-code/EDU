@props(['tabs' => [], 'active' => null, 'param' => 'tab'])
<div class="mb-5 border-b border-gray-200">
    <nav class="-mb-px flex gap-1 overflow-x-auto" aria-label="Sections">
        @foreach ($tabs as $key => $label)
            @php $on = (string) $active === (string) $key; @endphp
            <a href="{{ request()->fullUrlWithQuery([$param => $key, 'page' => null]) }}"
               class="whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium {{ $on ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-gray-500 hover:border-gray-300 hover:text-gray-700' }}"
               @if ($on) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</div>
