{{-- Shared by the screen view and the PDF; plain tables only. --}}
@php $pdf = $pdf ?? false; $cls = $pdf ? '' : 'fin-table'; @endphp
<div class="{{ $pdf ? '' : 'rounded-xl border border-gray-200 bg-white fin-scroll' }}">
@switch($report)
    @case('balance-sheet')
        <table class="{{ $cls }}">
            <thead><tr><th>Balance sheet as at {{ fin_date($data['as_of']) }}</th><th class="num">TZS</th></tr></thead>
            <tbody>
            @foreach (['asset' => 'Assets', 'liability' => 'Liabilities', 'equity' => 'Equity'] as $k => $label)
                <tr class="section"><td colspan="2"><strong>{{ $label }}</strong></td></tr>
                @forelse ($data['sections'][$k] as $r)
                    <tr><td style="padding-left:24px">{{ $r['account']?->label() ?? $r['label'] }}</td><td class="num">{{ fin_amount($r['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="2" style="padding-left:24px;color:#9ca3af">None</td></tr>
                @endforelse
                <tr><td><strong>Total {{ strtolower($label) }}</strong></td><td class="num"><strong>{{ fin_amount($data[$k === 'asset' ? 'assets' : ($k === 'liability' ? 'liabilities' : 'equity')]) }}</strong></td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><td>Liabilities + equity {{ $data['balanced'] ? '(balanced)' : '(OUT OF BALANCE)' }}</td><td class="num">{{ fin_amount($data['liabilities'] + $data['equity']) }}</td></tr></tfoot>
        </table>
        @break

    @case('profit-loss')
        <table class="{{ $cls }}">
            <thead><tr><th>Profit & loss {{ fin_date($data['from']) }} – {{ fin_date($data['to']) }}</th><th class="num">TZS</th></tr></thead>
            <tbody>
            @foreach (['revenue' => 'Revenue', 'cost_of_sales' => 'Cost of sales', 'expenses' => 'Operating expenses'] as $k => $label)
                <tr><td colspan="2"><strong>{{ $label }}</strong></td></tr>
                @forelse ($data['sections'][$k] as $r)
                    <tr><td style="padding-left:24px">{{ $r['account']->label() }}</td><td class="num">{{ fin_amount($r['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="2" style="padding-left:24px;color:#9ca3af">None</td></tr>
                @endforelse
                @if ($k === 'cost_of_sales')<tr><td><strong>Gross profit</strong> {{ $data['gross_margin'] !== null ? '('.$data['gross_margin'].'%)' : '' }}</td><td class="num"><strong>{{ fin_amount($data['gross_profit']) }}</strong></td></tr>@endif
            @endforeach
            </tbody>
            <tfoot><tr><td>Net profit {{ $data['net_margin'] !== null ? '('.$data['net_margin'].'%)' : '' }}</td><td class="num">{{ fin_amount($data['net_profit']) }}</td></tr></tfoot>
        </table>
        @break

    @case('cash-flow')
        <table class="{{ $cls }}">
            <thead><tr><th>Cash flow {{ fin_date($data['from']) }} – {{ fin_date($data['to']) }}</th><th class="num">TZS</th></tr></thead>
            <tbody>
            <tr><td><strong>Opening cash</strong></td><td class="num"><strong>{{ fin_amount($data['opening']) }}</strong></td></tr>
            @foreach ($data['groups'] as $g)
                <tr><td colspan="2"><strong>{{ $g['label'] }}</strong></td></tr>
                @forelse ($g['items'] as $i)
                    <tr><td style="padding-left:24px">{{ $i['label'] }}</td><td class="num">{{ fin_amount($i['amount']) }}</td></tr>
                @empty
                    <tr><td colspan="2" style="padding-left:24px;color:#9ca3af">None</td></tr>
                @endforelse
                <tr><td>Net {{ strtolower($g['label']) }}</td><td class="num">{{ fin_amount($g['total']) }}</td></tr>
            @endforeach
            </tbody>
            <tfoot><tr><td>Net change {{ fin_amount($data['net']) }} · Closing cash</td><td class="num">{{ fin_amount($data['closing']) }}</td></tr></tfoot>
        </table>
        @break

    @case('trial-balance')
        <table class="{{ $cls }}">
            <thead><tr><th>Code</th><th>Account</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
            <tbody>@forelse ($data['rows'] as $r)<tr><td>{{ $r['account']->code }}</td><td>{{ $r['account']->name }}</td><td class="num">{{ $r['debit'] ? fin_amount($r['debit']) : '' }}</td><td class="num">{{ $r['credit'] ? fin_amount($r['credit']) : '' }}</td></tr>@empty<tr><td colspan="4">No postings.</td></tr>@endforelse</tbody>
            <tfoot><tr><td colspan="2">Totals</td><td class="num">{{ fin_amount($data['debit']) }}</td><td class="num">{{ fin_amount($data['credit']) }}</td></tr></tfoot>
        </table>
        @break

    @case('ar-aging')
    @case('ap-aging')
        <table class="{{ $cls }}">
            <thead><tr>@foreach ($data['buckets'] as $b => $v)<th class="num">{{ $b === 'current' ? 'Not due' : $b.' days' }}</th>@endforeach<th class="num">Total</th></tr></thead>
            <tbody><tr>@foreach ($data['buckets'] as $v)<td class="num">{{ fin_amount($v) }}</td>@endforeach<td class="num"><strong>{{ fin_amount($data['total']) }}</strong></td></tr></tbody>
        </table>
        <br>
        <table class="{{ $cls }}">
            <thead><tr><th>{{ $report === 'ar-aging' ? 'Customer' : 'Supplier' }}</th><th>Document</th><th>Due</th><th class="num">Days late</th><th>Bucket</th><th class="num">Balance</th></tr></thead>
            <tbody>@forelse ($data['rows'] as $r)<tr><td>{{ $r['name'] }}</td><td>{{ $r['number'] }}</td><td>{{ fin_date($r['due']) }}</td><td class="num">{{ $r['days'] }}</td><td>{{ $r['bucket'] }}</td><td class="num">{{ fin_amount($r['balance']) }}</td></tr>@empty<tr><td colspan="6">Nothing outstanding.</td></tr>@endforelse</tbody>
        </table>
        @break

    @case('budget-variance')
        <table class="{{ $cls }}">
            <thead><tr><th>Account</th><th class="num">Annual budget</th><th class="num">Budget to date</th><th class="num">Actual</th><th class="num">Variance</th><th class="num">Used</th></tr></thead>
            <tbody>@forelse ($data['rows'] as $r)<tr><td>{{ $r['account']->label() }}</td><td class="num">{{ fin_amount($r['annual']) }}</td><td class="num">{{ fin_amount($r['ytd_budget']) }}</td><td class="num">{{ fin_amount($r['actual']) }}</td><td class="num">{{ fin_amount($r['variance']) }}</td><td class="num">{{ $r['used_pct'] !== null ? $r['used_pct'].'%' : '—' }}</td></tr>@empty<tr><td colspan="6">No approved budget or actuals for this selection.</td></tr>@endforelse</tbody>
            <tfoot><tr><td>Expenses total</td><td class="num">{{ fin_amount($data['totals']['annual']) }}</td><td class="num">{{ fin_amount($data['totals']['ytd_budget']) }}</td><td class="num">{{ fin_amount($data['totals']['actual']) }}</td><td colspan="2"></td></tr></tfoot>
        </table>
        @break

    @case('sales-by-product')
        <table class="{{ $cls }}">
            <thead><tr><th>#</th><th>Product</th><th class="num">Sales</th><th class="num">Customers</th><th class="num">Came back</th><th class="num">Revenue (TZS)</th><th class="num">Share</th><th class="num">Average sale</th><th>Last sale</th>@foreach ($data['months'] as $m)<th class="num">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $m)->format('M y') }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($data['rows'] as $i => $r)
                <tr><td>{{ $i + 1 }}</td><td><strong>{{ $r['product'] }}</strong></td><td class="num">{{ $r['sales'] }}</td><td class="num">{{ $r['customers'] }}</td><td class="num">{{ $r['repeat'] }}</td><td class="num">{{ fin_amount($r['revenue']) }}</td><td class="num">{{ $r['share'] }}%</td><td class="num">{{ fin_amount($r['average']) }}</td><td>{{ fin_date($r['last']) }}</td>@foreach ($data['months'] as $m)<td class="num">{{ $r['by_month'][$m] ?? '·' }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ 9 + count($data['months']) }}" style="color:#9ca3af">No invoices in this period.</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr><td></td><td>Total</td><td class="num">{{ $data['sales'] }}</td><td class="num">{{ $data['customers'] }}</td><td></td><td class="num">{{ fin_amount($data['total']) }}</td><td class="num">100%</td><td></td><td></td>@foreach ($data['months'] as $m)<td></td>@endforeach</tr></tfoot>
        </table>
        @if (! $pdf)<p class="mt-2 px-1 text-xs text-gray-500">Counted from issued and paid invoices (main-site payments become paid invoices the moment they are approved). Sales = invoices; "Came back" = customers who bought the same product more than once. Month columns show the number of sales.</p>@endif
        @break

    @case('general-ledger')
        <table class="{{ $cls }}">
            <thead><tr><th colspan="6">{{ $data['account']->label() }}</th></tr><tr><th>Date</th><th>Entry</th><th>Description</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance</th></tr></thead>
            <tbody>
            <tr><td colspan="5">Opening balance</td><td class="num">{{ fin_amount($data['opening']) }}</td></tr>
            @foreach ($data['rows'] as $r)<tr><td>{{ fin_date($r['line']->entry->entry_date) }}</td><td>{{ $r['line']->entry->number }}</td><td>{{ \Illuminate\Support\Str::limit($r['line']->description ?: $r['line']->entry->memo, 60) }}</td><td class="num">{{ (float) $r['line']->debit ? fin_amount($r['line']->debit) : '' }}</td><td class="num">{{ (float) $r['line']->credit ? fin_amount($r['line']->credit) : '' }}</td><td class="num">{{ fin_amount($r['balance']) }}</td></tr>@endforeach
            </tbody>
            <tfoot><tr><td colspan="5">Closing balance (debit positive)</td><td class="num">{{ fin_amount($data['closing']) }}</td></tr></tfoot>
        </table>
        @break
@endswitch
</div>
