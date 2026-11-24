<x-fin.layout title="Financial reports" module="reports">
    <x-fin.page-head no="15" title="Financial reports" subtitle="Management and statutory reports generated from the ledger. Choose a period, compare, and export to PDF or CSV." />
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($catalog as $key => [$title, $desc])
            <a href="{{ route('fin.reports.show', $key) }}" class="group flex flex-col rounded-xl border border-gray-200 bg-white p-5 hover:border-indigo-300">
                <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-indigo-50 text-indigo-600"><x-fin.icon :name="in_array($key, ['ar-aging', 'ap-aging']) ? 'clock' : ($key === 'cash-flow' ? 'wallet' : ($key === 'budget-variance' ? 'pie' : 'report'))" class="h-5 w-5" /></span>
                <span class="mt-4 text-sm font-semibold text-gray-900 group-hover:text-indigo-700">{{ $title }}</span>
                <span class="mt-1 text-xs text-gray-500">{{ $desc }}</span>
                <span class="mt-4 inline-flex items-center gap-1 text-xs font-medium text-indigo-600">Open <x-fin.icon name="chevron-right" class="h-3 w-3" /></span>
            </a>
        @endforeach
    </div>
</x-fin.layout>
