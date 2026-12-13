<x-layouts.admin title="Valuable Customers" header="Valuable Customers">

    @php($seesUsers = auth()->user()->can('users.view'))
    @php($quietSince = now()->subDays(\App\Services\ReportService::FOLLOW_UP_DAYS))

    <form method="GET" action="{{ route('admin.reports.customers') }}" class="mt-4 flex flex-wrap items-end gap-3">
        <div>
            <label for="days" class="mbui-label">Period</label>
            <select id="days" name="days" class="mbui-input mt-1" onchange="this.form.submit()">
                @foreach ([0 => 'All time', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'] as $value => $label)
                    <option value="{{ $value }}" @selected($days === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="sort" class="mbui-label">Rank by</label>
            <select id="sort" name="sort" class="mbui-input mt-1" onchange="this.form.submit()">
                @foreach (\App\Services\ReportService::CUSTOMER_SORTS as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <noscript><x-mbui.button type="submit" variant="secondary">Show</x-mbui.button></noscript>
    </form>

    <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            'Paying customers' => number_format($summary['customers']),
            'They spent' => 'TZS '.number_format($summary['total']),
            'Bought more than once' => number_format($summary['repeat']),
            'Quiet for 30+ days' => number_format($summary['follow_up']),
        ] as $label => $value)
            <div class="mbui-card p-5">
                <p class="mbui-section-label">{{ $label }}</p>
                <p class="mt-2 text-2xl font-bold text-gray-900">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    @if ($first)
        <div class="mbui-card mt-4 p-5">
            <p class="mbui-section-label">First customer</p>
            <p class="mt-1 text-lg font-bold text-gray-900">
                @if ($seesUsers)
                    <a href="{{ route('admin.users.show', $first->user) }}" class="mbui-anchor">{{ $first->user->name }}</a>
                @else
                    {{ $first->user->name }}
                @endif
            </p>
            <p class="text-sm text-gray-500">First confirmed order on {{ $first->created_at->format('d M Y') }} · TZS {{ number_format((float) $first->amount) }}@if ($seesUsers) · {{ $first->user->email }}@endif</p>
        </div>
    @endif

    <div class="mbui-card mt-5 overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-gray-200 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                <tr>
                    <th class="px-4 py-3">#</th>
                    <th class="px-4 py-3">Customer</th>
                    <th class="px-4 py-3 text-right">Orders</th>
                    <th class="px-4 py-3 text-right">Total (TZS)</th>
                    <th class="px-4 py-3">First bought</th>
                    <th class="px-4 py-3">Last bought</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($customers as $row)
                    @php($last = \Illuminate\Support\Carbon::parse($row->last_at))
                    <tr>
                        <td class="px-4 py-3 text-gray-500">{{ $customers->firstItem() + $loop->index }}</td>
                        <td class="px-4 py-3">
                            @if ($seesUsers)
                                <a href="{{ route('admin.users.show', $row->user) }}" class="mbui-anchor font-semibold">{{ $row->user->name }}</a>
                                <span class="block text-xs text-gray-500">{{ $row->user->email }}@if ($row->user->phone) · {{ $row->user->phone }}@endif</span>
                            @else
                                <span class="font-semibold text-gray-900">{{ $row->user->name }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right text-gray-900">{{ number_format($row->orders_count) }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900">{{ number_format((float) $row->total) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ \Illuminate\Support\Carbon::parse($row->first_at)->format('d M Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $last->format('d M Y') }}</td>
                        <td class="px-4 py-3">
                            @if ($last->lt($quietSince))
                                <x-mbui.badge appearance="warning">Follow up</x-mbui.badge>
                            @else
                                <x-mbui.badge appearance="success">Active</x-mbui.badge>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-gray-500">No confirmed orders in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $customers->links() }}</div>

    <p class="mt-3 text-xs text-gray-500">Counts confirmed orders only; admin accounts, our own test account and research work requests are not included.</p>

</x-layouts.admin>
