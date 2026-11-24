<?php

namespace App\Finance\Services;

use App\Finance\Models\Bill;
use App\Finance\Models\GlAccount;
use App\Finance\Models\Invoice;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\JournalLine;
use App\Finance\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Statements are always calculated from the ledger, never typed (blueprint p.23 rule 02). */
class ReportService
{
    public const CATALOG = [
        'balance-sheet' => ['Balance sheet', 'Assets, liabilities and equity at a date'],
        'profit-loss' => ['Profit & loss', 'Revenue less cost of sales and operating expenses'],
        'cash-flow' => ['Cash flow', 'Money in and out of bank, cash and mobile accounts'],
        'trial-balance' => ['Trial balance', 'Every account’s debit and credit balance'],
        'ar-aging' => ['Receivables aging', 'Who owes MbunieHub and for how long'],
        'ap-aging' => ['Payables aging', 'What MbunieHub owes suppliers and when'],
        'budget-variance' => ['Budget variance', 'Actual spending against the approved budget'],
        'general-ledger' => ['General ledger', 'All posted lines for one account'],
        'sales-by-product' => ['Sales by product', 'Which products sell most, to how many customers and for how much'],
    ];

    public function __construct(private LedgerService $ledger)
    {
    }

    /** @return array{rows:list<array>, debit:float, credit:float} */
    public function trialBalance(?string $from, string $to): array
    {
        $mov = $this->ledger->movements($from, $to);
        $accounts = GlAccount::whereIn('id', array_keys($mov))->orderBy('code')->get();
        $rows = [];
        $td = $tc = 0.0;
        foreach ($accounts as $a) {
            $bal = $mov[$a->id] ?? 0;
            if (Money::equals($bal, 0)) {
                continue;
            }
            $rows[] = ['account' => $a, 'debit' => $bal > 0 ? $bal : 0, 'credit' => $bal < 0 ? -$bal : 0];
            $td += max($bal, 0);
            $tc += max(-$bal, 0);
        }

        return ['rows' => $rows, 'debit' => Money::round($td), 'credit' => Money::round($tc)];
    }

    public function profitAndLoss(string $from, string $to, ?int $departmentId = null): array
    {
        $mov = $this->ledger->movements($from, $to, null, $departmentId, true);
        $accounts = GlAccount::whereIn('type', ['revenue', 'expense'])->whereIn('id', array_keys($mov))->orderBy('code')->get();
        $sections = ['revenue' => [], 'cost_of_sales' => [], 'expenses' => []];
        foreach ($accounts as $a) {
            $v = $mov[$a->id] ?? 0;
            if ($a->type === 'revenue') {
                $sections['revenue'][] = ['account' => $a, 'amount' => Money::round(-$v)];
            } elseif ($a->subtype === 'cost_of_sales') {
                $sections['cost_of_sales'][] = ['account' => $a, 'amount' => Money::round($v)];
            } else {
                $sections['expenses'][] = ['account' => $a, 'amount' => Money::round($v)];
            }
        }
        $rev = array_sum(array_column($sections['revenue'], 'amount'));
        $cos = array_sum(array_column($sections['cost_of_sales'], 'amount'));
        $exp = array_sum(array_column($sections['expenses'], 'amount'));
        $gross = $rev - $cos;
        $net = $gross - $exp;

        return [
            'from' => $from, 'to' => $to, 'sections' => $sections,
            'revenue' => Money::round($rev), 'cost_of_sales' => Money::round($cos), 'gross_profit' => Money::round($gross),
            'expenses' => Money::round($exp), 'net_profit' => Money::round($net),
            'gross_margin' => $rev > 0 ? round($gross / $rev * 100, 1) : null,
            'net_margin' => $rev > 0 ? round($net / $rev * 100, 1) : null,
        ];
    }

    public function balanceSheet(string $asOf): array
    {
        $mov = $this->ledger->movements(null, $asOf);
        $accounts = GlAccount::whereIn('id', array_keys($mov))->orderBy('code')->get();
        $out = ['asset' => [], 'liability' => [], 'equity' => []];
        $earnings = 0.0;
        foreach ($accounts as $a) {
            $v = $mov[$a->id] ?? 0;
            if (in_array($a->type, ['revenue', 'expense'], true)) {
                $earnings -= $v; // revenue credits are negative
                continue;
            }
            $amount = $a->type === 'asset' ? $v : -$v;
            if (! Money::equals($amount, 0)) {
                $out[$a->type][] = ['account' => $a, 'amount' => Money::round($amount)];
            }
        }
        $out['equity'][] = ['account' => null, 'label' => 'Current and accumulated earnings (from P&L)', 'amount' => Money::round($earnings)];
        $assets = array_sum(array_column($out['asset'], 'amount'));
        $liab = array_sum(array_column($out['liability'], 'amount'));
        $equity = array_sum(array_column($out['equity'], 'amount'));

        return [
            'as_of' => $asOf, 'sections' => $out, 'assets' => Money::round($assets), 'liabilities' => Money::round($liab),
            'equity' => Money::round($equity), 'balanced' => Money::equals($assets, $liab + $equity),
        ];
    }

    /** Direct-method cash flow from entries that touch cash accounts. */
    public function cashFlow(string $from, string $to): array
    {
        $cashIds = GlAccount::where('subtype', 'cash')->pluck('id')->all();
        $groups = [
            'operating' => ['label' => 'Operating activities', 'items' => []],
            'investing' => ['label' => 'Investing activities', 'items' => []],
            'financing' => ['label' => 'Financing activities', 'items' => []],
        ];
        $map = [
            'capital' => 'financing', 'loan_repayment' => 'financing', 'opening' => 'financing',
            'invoice_payment' => 'operating', 'main_payment' => 'operating', 'bill_payment' => 'operating', 'expense' => 'operating',
            'expense_payment' => 'operating', 'payroll_payment' => 'operating', 'statutory_payment' => 'operating', 'tax_payment' => 'operating',
            'bank_adjustment' => 'operating', 'manual' => 'operating', 'reversal' => 'operating',
        ];
        $labels = [
            'invoice_payment' => 'Collections from customers', 'main_payment' => 'Main-site sales received', 'bill_payment' => 'Payments to suppliers',
            'expense' => 'Operating expenses paid', 'expense_payment' => 'Staff claims reimbursed', 'payroll_payment' => 'Salaries paid',
            'statutory_payment' => 'Statutory contributions paid', 'tax_payment' => 'Taxes paid', 'capital' => 'Owner capital and loans',
            'loan_repayment' => 'Loan repayments', 'opening' => 'Opening balances', 'bank_adjustment' => 'Bank charges and interest',
            'manual' => 'Other (manual journals)', 'reversal' => 'Reversals',
        ];
        $lines = JournalLine::query()->join('finance_journal_entries as e', 'e.id', '=', 'finance_journal_lines.journal_entry_id')
            ->whereIn('e.status', ['posted', 'reversed'])->whereIn('finance_journal_lines.gl_account_id', $cashIds ?: [0])
            ->whereBetween('e.entry_date', [$from, $to])
            ->where('e.source_type', '!=', 'transfer') // internal moves net to zero
            ->selectRaw('e.source_type as st, SUM(finance_journal_lines.debit - finance_journal_lines.credit) as net')
            ->groupBy('e.source_type')->get();
        foreach ($lines as $l) {
            $g = $map[$l->st] ?? 'operating';
            $groups[$g]['items'][] = ['label' => $labels[$l->st] ?? ucfirst(str_replace('_', ' ', (string) $l->st)), 'amount' => Money::round($l->net)];
        }
        foreach ($groups as $k => $g) {
            $groups[$k]['total'] = Money::round(array_sum(array_column($g['items'], 'amount')));
        }
        $opening = array_sum(array_map(fn ($id) => $this->ledger->balance($id, null, Carbon::parse($from)->subDay()->toDateString()), $cashIds));
        $net = array_sum(array_column($groups, 'total'));

        return ['from' => $from, 'to' => $to, 'groups' => $groups, 'opening' => Money::round($opening), 'net' => Money::round($net), 'closing' => Money::round($opening + $net)];
    }

    public function arAging(string $asOf): array
    {
        return $this->aging(Invoice::with('customer')->whereIn('status', Invoice::OPEN_STATUSES)->whereDate('issue_date', '<=', $asOf)->get(),
            $asOf, fn ($i) => $i->customer?->name, fn ($i) => $i->balance());
    }

    public function apAging(string $asOf): array
    {
        return $this->aging(Bill::with('supplier')->whereIn('status', Bill::OPEN_STATUSES)->whereDate('bill_date', '<=', $asOf)->get(),
            $asOf, fn ($b) => $b->supplier?->name, fn ($b) => $b->balance());
    }

    /** Monthly revenue, expenses and closing cash for the last $months months. */
    public function monthlyTrend(int $months = 6): array
    {
        $revIds = GlAccount::where('type', 'revenue')->pluck('id')->all();
        $expIds = GlAccount::where('type', 'expense')->pluck('id')->all();
        $cashIds = GlAccount::where('subtype', 'cash')->pluck('id')->all();
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $s = today()->startOfMonth()->subMonthsNoOverflow($i);
            $e = $s->copy()->endOfMonth();
            $rev = -array_sum($this->ledger->movements($s->toDateString(), $e->toDateString(), $revIds ?: [0], null, true));
            $exp = array_sum($this->ledger->movements($s->toDateString(), $e->toDateString(), $expIds ?: [0], null, true));
            $cash = array_sum($this->ledger->movements(null, $e->toDateString(), $cashIds ?: [0]));
            $out[] = ['label' => $s->format('M y'), 'revenue' => Money::round($rev), 'expenses' => Money::round($exp),
                'profit' => Money::round($rev - $exp), 'cash' => Money::round($cash)];
        }

        return $out;
    }

    public function generalLedger(int $accountId, string $from, string $to): array
    {
        $account = GlAccount::findOrFail($accountId);
        $opening = $this->ledger->balance($accountId, null, Carbon::parse($from)->subDay()->toDateString());
        $lines = JournalLine::with('entry')->select('finance_journal_lines.*')
            ->join('finance_journal_entries as e', 'e.id', '=', 'finance_journal_lines.journal_entry_id')
            ->whereIn('e.status', ['posted', 'reversed'])->where('finance_journal_lines.gl_account_id', $accountId)
            ->whereBetween('e.entry_date', [$from, $to])->orderBy('e.entry_date')->orderBy('e.id')->get();
        $running = $opening;
        $rows = $lines->map(function ($l) use (&$running) {
            $running += (float) $l->debit - (float) $l->credit;

            return ['line' => $l, 'balance' => Money::round($running)];
        });

        return ['account' => $account, 'opening' => $opening, 'rows' => $rows, 'closing' => Money::round($running)];
    }

    /** Source documents for a CSV export of a report. @return list<list<string|float>> */
    /**
     * Sales by product from issued and paid invoice lines in the period (drafts and voided
     * invoices are left out). A line without a product is grouped under its description.
     */
    public function salesByProduct(string $from, string $to): array
    {
        $lines = \Illuminate\Support\Facades\DB::table('finance_document_lines as d')
            ->join('finance_invoices as i', fn ($j) => $j->on('i.id', '=', 'd.document_id')->where('d.document_type', '=', 'invoice'))
            ->leftJoin('products as pr', 'pr.id', '=', 'd.product_id')
            ->whereNotIn('i.status', ['draft', 'void', 'cancelled'])
            ->whereBetween('i.issue_date', [$from, $to])
            ->get(['d.line_total', 'i.id as invoice_id', 'i.customer_id', 'i.issue_date', \Illuminate\Support\Facades\DB::raw('COALESCE(pr.name, d.description) as product')]);

        $months = $lines->map(fn ($l) => substr((string) $l->issue_date, 0, 7))->unique()->sort()->values()->all();
        $total = (float) $lines->sum('line_total');
        $rows = $lines->groupBy('product')->map(function ($g, $product) use ($total) {
            $revenue = (float) $g->sum('line_total');
            $sales = $g->pluck('invoice_id')->unique()->count();
            $perCustomer = $g->groupBy('customer_id')->map(fn ($c) => $c->pluck('invoice_id')->unique()->count());

            return [
                'product' => (string) $product,
                'sales' => $sales,
                'customers' => $perCustomer->count(),
                'repeat' => $perCustomer->filter(fn ($n) => $n > 1)->count(),
                'revenue' => Money::round($revenue),
                'share' => $total > 0 ? round($revenue / $total * 100, 1) : 0.0,
                'average' => Money::round($revenue / max(1, $sales)),
                'last' => (string) $g->max('issue_date'),
                'by_month' => $g->groupBy(fn ($l) => substr((string) $l->issue_date, 0, 7))->map(fn ($m) => $m->pluck('invoice_id')->unique()->count())->all(),
            ];
        })->sortByDesc('sales')->values()->all();

        return ['from' => $from, 'to' => $to, 'rows' => $rows, 'months' => $months, 'total' => Money::round($total),
            'sales' => $lines->pluck('invoice_id')->unique()->count(), 'customers' => $lines->pluck('customer_id')->unique()->count()];
    }

    public function toCsvRows(string $report, array $data): array
    {
        return match ($report) {
            'trial-balance' => array_merge([['Code', 'Account', 'Debit', 'Credit']],
                array_map(fn ($r) => [$r['account']->code, $r['account']->name, $r['debit'], $r['credit']], $data['rows']),
                [['', 'Total', $data['debit'], $data['credit']]]),
            'profit-loss' => $this->sectionRows(['Section', 'Account', 'Amount'], $data['sections'],
                fn ($k, $r) => [$k, $r['account']->label(), $r['amount']],
                [['', 'Gross profit', $data['gross_profit']], ['', 'Net profit', $data['net_profit']]]),
            'balance-sheet' => $this->sectionRows(['Section', 'Account', 'Amount'], $data['sections'],
                fn ($k, $r) => [$k, $r['account']?->label() ?? $r['label'], $r['amount']],
                [['', 'Total assets', $data['assets']], ['', 'Total liabilities', $data['liabilities']], ['', 'Total equity', $data['equity']]]),
            'cash-flow' => $this->sectionRows(['Activity', 'Item', 'Amount'],
                collect($data['groups'])->mapWithKeys(fn ($g) => [$g['label'] => $g['items']])->all(),
                fn ($k, $r) => [$k, $r['label'], $r['amount']],
                [['', 'Opening cash', $data['opening']], ['', 'Net change', $data['net']], ['', 'Closing cash', $data['closing']]]),
            'ar-aging', 'ap-aging' => array_merge([['Name', 'Document', 'Due date', 'Days overdue', 'Bucket', 'Balance']],
                array_map(fn ($r) => [$r['name'], $r['number'], $r['due'], $r['days'], $r['bucket'], $r['balance']], $data['rows'])),
            'budget-variance' => array_merge([['Account', 'Annual budget', 'Budget to date', 'Actual', 'Variance', 'Used %']],
                array_map(fn ($r) => [$r['account']->label(), $r['annual'], $r['ytd_budget'], $r['actual'], $r['variance'], $r['used_pct']], $data['rows'])),
            'sales-by-product' => array_merge([array_merge(['Product', 'Sales', 'Customers', 'Repeat customers', 'Revenue (TZS)', 'Share %', 'Average sale', 'Last sale'], $data['months'])],
                array_map(fn ($r) => array_merge([$r['product'], $r['sales'], $r['customers'], $r['repeat'], $r['revenue'], $r['share'], $r['average'], $r['last']],
                    array_map(fn ($m) => $r['by_month'][$m] ?? 0, $data['months'])), $data['rows']),
                [['Total', $data['sales'], $data['customers'], '', $data['total']]]),
            'general-ledger' => array_merge([['Date', 'Entry', 'Memo', 'Debit', 'Credit', 'Balance']], [['', '', 'Opening balance', '', '', $data['opening']]],
                $data['rows']->map(fn ($r) => [$r['line']->entry->entry_date->toDateString(), $r['line']->entry->number, $r['line']->description ?? $r['line']->entry->memo,
                    $r['line']->debit, $r['line']->credit, $r['balance']])->all()),
            default => [],
        };
    }

    public function postedEntryCount(): int
    {
        return JournalEntry::where('status', 'posted')->count();
    }

    private function sectionRows(array $header, array $sections, callable $row, array $footer): array
    {
        $out = [$header];
        foreach ($sections as $key => $items) {
            foreach ($items as $item) {
                $out[] = $row($key, $item);
            }
        }

        return array_merge($out, $footer);
    }

    private function aging(Collection $docs, string $asOf, callable $name, callable $balance): array
    {
        $buckets = ['current' => 0.0, '1-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];
        $rows = [];
        $date = Carbon::parse($asOf);
        foreach ($docs as $d) {
            $bal = $balance($d);
            if ($bal <= Money::EPSILON) {
                continue;
            }
            $days = $d->due_date->lt($date) ? (int) $d->due_date->diffInDays($date) : 0;
            $bucket = match (true) {
                $days <= 0 => 'current', $days <= 30 => '1-30', $days <= 60 => '31-60', $days <= 90 => '61-90', default => '90+',
            };
            $buckets[$bucket] += $bal;
            $rows[] = ['doc' => $d, 'name' => $name($d), 'number' => $d->number, 'due' => $d->due_date->toDateString(),
                'days' => $days, 'bucket' => $bucket, 'balance' => Money::round($bal)];
        }
        usort($rows, fn ($a, $b) => $b['days'] <=> $a['days']);

        return ['as_of' => $asOf, 'rows' => $rows, 'buckets' => array_map(fn ($v) => Money::round($v), $buckets), 'total' => Money::round(array_sum($buckets))];
    }
}
