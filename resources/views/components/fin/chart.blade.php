@props(['type' => 'bar', 'labels' => [], 'datasets' => [], 'height' => 'h-64', 'money' => true])
@php
    $hasData = collect($datasets)->pluck('data')->flatten()->filter(fn ($v) => (float) $v != 0)->isNotEmpty();
@endphp
@if ($hasData)
    <div class="relative {{ $height }}">
        @php $chartCfg = json_encode(['type' => $type, 'labels' => array_values($labels), 'datasets' => $datasets, 'money' => $money]); @endphp
        <canvas data-chart="{{ $chartCfg }}" aria-label="Chart" role="img"></canvas>
    </div>
@else
    <div class="flex {{ $height }} flex-col items-center justify-center rounded-lg border border-dashed border-gray-200 text-center">
        <x-fin.icon name="chart" class="h-6 w-6 text-gray-300" />
        <p class="mt-2 text-sm text-gray-500">No posted data for this period yet.</p>
        <p class="text-xs text-gray-400">Charts only show real ledger data.</p>
    </div>
@endif
