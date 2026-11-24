<x-fin.layout title="Alerts">
    <x-fin.page-head title="Alerts" subtitle="What needs attention across Finance right now." />
    <x-fin.card flush>
        @forelse ($alerts as $a)
            <a href="{{ $a['url'] }}" class="flex items-center gap-4 border-b border-gray-100 px-5 py-4 last:border-0 hover:bg-gray-50">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full {{ ['danger' => 'bg-red-50 text-red-600', 'warning' => 'bg-amber-50 text-amber-600', 'info' => 'bg-indigo-50 text-indigo-600'][$a['level']] ?? 'bg-gray-100 text-gray-500' }}">
                    <x-fin.icon :name="$a['level'] === 'info' ? 'bell' : 'alert'" class="h-5 w-5" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-gray-900">{{ $a['title'] }}</span>
                    <span class="block text-xs text-gray-500">{{ $a['detail'] }}</span>
                </span>
                <x-fin.icon name="chevron-right" class="h-4 w-4 text-gray-400" />
            </a>
        @empty
            <x-fin.empty title="All clear" icon="check">No overdue documents, deadlines or waiting approvals.</x-fin.empty>
        @endforelse
    </x-fin.card>
</x-fin.layout>
