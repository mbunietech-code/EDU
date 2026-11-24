<x-hr.layout title="My tasks">
    <x-hr.page-head title="My tasks" subtitle="Assigned to you from onboarding, exit clearances and performance reviews." />
    <x-hr.card flush>
        @forelse ($tasks as $t)
            <a href="{{ $t['url'] }}" class="flex items-center gap-4 border-b border-gray-100 px-5 py-4 last:border-0 hover:bg-gray-50">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-indigo-50 text-indigo-600"><x-hr.icon name="tasks" class="h-4 w-4" /></span>
                <span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-gray-900">{{ $t['title'] }}</span><span class="text-xs text-gray-500">{{ $t['meta'] }}</span></span>
                <x-hr.icon name="chevron-right" class="h-4 w-4 text-gray-400" />
            </a>
        @empty
            <x-hr.empty title="You have no open tasks" icon="check" />
        @endforelse
    </x-hr.card>
</x-hr.layout>
