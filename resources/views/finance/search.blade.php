<x-fin.layout title="Search">
    <x-fin.page-head title="Search finance" subtitle="Invoices, bills, customers, suppliers, journals and expenses." />
    <form method="GET" class="mb-6 max-w-xl" role="search">
        <div class="flex gap-2">
            <input name="q" value="{{ $q }}" autofocus minlength="2" placeholder="Type a number, name or reference…"
                   class="block w-full rounded-lg border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" aria-label="Search">
            <x-fin.btn icon="search">Search</x-fin.btn>
        </div>
    </form>
    @if (mb_strlen($q) < 2)
        <x-fin.card><x-fin.empty title="Start typing to search" icon="search">Use at least two characters.</x-fin.empty></x-fin.card>
    @elseif (! $results)
        <x-fin.card><x-fin.empty title="No matches for “{{ $q }}”" icon="search">Try a document number such as INV-2026-0001 or a name.</x-fin.empty></x-fin.card>
    @else
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            @foreach ($results as $group => $items)
                <x-fin.card :title="$group" flush>
                    @foreach ($items as $r)
                        <a href="{{ $r['url'] }}" class="flex items-center justify-between gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50">
                            <span class="truncate text-sm font-medium text-gray-900">{{ $r['label'] }}</span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $r['meta'] }}</span>
                        </a>
                    @endforeach
                </x-fin.card>
            @endforeach
        </div>
    @endif
</x-fin.layout>
