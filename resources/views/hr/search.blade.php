<x-hr.layout title="Search">
    <x-hr.page-head title="Search" subtitle="People, documents and vacancies you are allowed to see. Confidential cases never appear in search." />
    <form method="GET" class="mb-6 flex max-w-xl gap-2" role="search">
        <input name="q" value="{{ $q }}" autofocus placeholder="Name, person ID, email, document…" class="block w-full rounded-lg border-gray-300 text-sm" aria-label="Search">
        <x-hr.btn icon="search">Search</x-hr.btn>
    </form>
    @if (mb_strlen($q) < 2)
        <x-hr.card><x-hr.empty title="Type at least two characters" icon="search" /></x-hr.card>
    @elseif (! $results)
        <x-hr.card><x-hr.empty title="No matches for “{{ $q }}”" icon="search" /></x-hr.card>
    @else
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            @foreach ($results as $group => $items)
                <x-hr.card :title="$group" flush>
                    @foreach ($items as $r)
                        <a href="{{ $r['url'] }}" class="flex justify-between gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0 hover:bg-gray-50"><span class="font-medium">{{ $r['label'] }}</span><span class="text-xs text-gray-500">{{ $r['meta'] }}</span></a>
                    @endforeach
                </x-hr.card>
            @endforeach
        </div>
    @endif
</x-hr.layout>
