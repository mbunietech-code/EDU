<x-fin.layout :title="$meta[0]" module="reports" :crumbs="[$meta[0] => null]">
    <x-fin.page-head :title="$meta[0]" :subtitle="$meta[1]">
        @if (fin_can('finance.reports.export'))
            <x-fin.btn variant="secondary" icon="download" :href="route('fin.reports.export', array_merge([$report, 'csv'], request()->query()))">CSV</x-fin.btn>
            <x-fin.btn variant="secondary" icon="printer" :href="route('fin.reports.export', array_merge([$report, 'pdf'], request()->query()))">PDF</x-fin.btn>
        @endif
    </x-fin.page-head>

    <form method="GET" class="fin-filter rounded-xl border border-gray-200 bg-white p-4">
        @if (! in_array($report, ['balance-sheet', 'trial-balance', 'ar-aging', 'ap-aging', 'budget-variance']))
            <div><label class="mb-1 block text-xs font-medium text-gray-500">From</label><input type="date" name="from" value="{{ $from }}" class="rounded-lg border-gray-300 text-sm"></div>
        @endif
        @if ($report !== 'budget-variance')
            <div><label class="mb-1 block text-xs font-medium text-gray-500">{{ in_array($report, ['balance-sheet', 'trial-balance', 'ar-aging', 'ap-aging']) ? 'As at' : 'To' }}</label><input type="date" name="to" value="{{ $to }}" class="rounded-lg border-gray-300 text-sm"></div>
        @else
            <div><label class="mb-1 block text-xs font-medium text-gray-500">Fiscal year</label><input type="number" name="year" value="{{ request('year', \App\Finance\Support\FinanceSettings::fiscalYearOf(today())) }}" class="w-28 rounded-lg border-gray-300 text-sm"></div>
        @endif
        @if (in_array($report, ['profit-loss', 'budget-variance']))
            <div><label class="mb-1 block text-xs font-medium text-gray-500">Cost centre</label><select name="department" class="rounded-lg border-gray-300 text-sm"><option value="">Whole company</option>@foreach ($departments as $id => $n)<option value="{{ $id }}" @selected((string) request('department') === (string) $id)>{{ $n }}</option>@endforeach</select></div>
        @endif
        @if ($report === 'general-ledger')
            <div class="min-w-[16rem]"><label class="mb-1 block text-xs font-medium text-gray-500">Account</label><select name="account" class="w-full rounded-lg border-gray-300 text-sm">@foreach ($accounts as $id => $n)<option value="{{ $id }}" @selected((int) request('account', $data['account']->id) === $id)>{{ $n }}</option>@endforeach</select></div>
        @endif
        <x-fin.btn variant="secondary" icon="filter">Generate</x-fin.btn>
    </form>

    <div class="mt-6">
        @include('finance.reports.body')
    </div>
</x-fin.layout>
