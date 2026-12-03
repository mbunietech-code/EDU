<?php

namespace App\Finance\Services;

use App\Finance\Support\Audit;
use App\Finance\Support\Money;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The operating model for the software business, as agreed with the Finance
 * team:
 *
 *   sale price - wholesale cost = gross profit
 *   the cost goes back to capital (capital stays constant)
 *   gross profits from every product form one pool
 *   a product that sells below cost is covered from that pool
 *   operating expenses (petty cash, payroll, ...) come off the pool
 *
 * This is a management view built from invoices and the unit cost set on each
 * product. It does not post anything: the ledger remains the source of truth.
 */
class BusinessModelService
{
    private const SKIP_EXPENSE_STATUS = ['void', 'rejected', 'cancelled', 'draft'];

    public function __construct(private PettyCashService $pettyCash)
    {
    }

    /**
     * @return array{rows: array<int,array<string,mixed>>, totals: array<string,float|int>, capital: array<string,float>, products: \Illuminate\Support\Collection<int,Product>, missing_cost: int}
     */
    public function overview(?string $from = null, ?string $to = null): array
    {
        $hasSales = Schema::hasTable('finance_document_lines') && Schema::hasTable('finance_invoices');
        $hasExpenses = Schema::hasTable('finance_expenses') && Schema::hasColumn('finance_expenses', 'status');

        $sales = $hasSales
            ? DB::table('finance_document_lines as d')
                ->join('finance_invoices as i', fn ($j) => $j->on('i.id', '=', 'd.document_id')->where('d.document_type', '=', 'invoice'))
                ->whereNotNull('d.product_id')
                ->whereNotIn('i.status', ['draft', 'void', 'cancelled'])
                ->when($from, fn ($q) => $q->where('i.issue_date', '>=', $from))
                ->when($to, fn ($q) => $q->where('i.issue_date', '<=', $to))
                ->groupBy('d.product_id')
                ->selectRaw('d.product_id, SUM(d.quantity) as units, SUM(d.line_total) as revenue')
                ->get()->keyBy('product_id')
            : collect();

        $productPurchases = $hasExpenses
            ? DB::table('finance_expenses')
                ->whereNotNull('product_id')
                ->whereNotIn('status', self::SKIP_EXPENSE_STATUS)
                ->when($from, fn ($q) => $q->where('spent_at', '>=', $from))
                ->when($to, fn ($q) => $q->where('spent_at', '<=', $to))
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(amount) as total')
                ->get()->keyBy('product_id')
            : collect();

        $operatingExpenses = $hasExpenses
            ? (float) DB::table('finance_expenses')
                ->whereNull('product_id')
                ->whereNotIn('status', self::SKIP_EXPENSE_STATUS)
                ->when(Schema::hasColumn('finance_expenses', 'expense_type'), fn ($q) => $q->where(
                    fn ($w) => $w->whereNull('expense_type')->orWhere('expense_type', '!=', 'product_accounts')
                ))
                ->when(Schema::hasColumn('finance_expenses', 'source_type'), fn ($q) => $q->where(
                    fn ($w) => $w->whereNull('source_type')->orWhere('source_type', 'not like', 'asset:%')
                ))
                ->when($from, fn ($q) => $q->where('spent_at', '>=', $from))
                ->when($to, fn ($q) => $q->where('spent_at', '<=', $to))
                ->sum('amount')
            : 0.0;

        $unassignedSales = $hasSales
            ? DB::table('finance_document_lines as d')
                ->join('finance_invoices as i', fn ($j) => $j->on('i.id', '=', 'd.document_id')->where('d.document_type', '=', 'invoice'))
                ->whereNull('d.product_id')
                ->whereNotIn('i.status', ['draft', 'void', 'cancelled'])
                ->when($from, fn ($q) => $q->where('i.issue_date', '>=', $from))
                ->when($to, fn ($q) => $q->where('i.issue_date', '<=', $to))
                ->selectRaw('COALESCE(SUM(d.quantity), 0) as units, COALESCE(SUM(d.line_total), 0) as revenue')
                ->first()
            : null;

        $unassignedCost = $hasExpenses
            ? (float) DB::table('finance_expenses')
                ->whereNull('product_id')
                ->where('expense_type', 'product_accounts')
                ->whereNotIn('status', self::SKIP_EXPENSE_STATUS)
                ->when($from, fn ($q) => $q->where('spent_at', '>=', $from))
                ->when($to, fn ($q) => $q->where('spent_at', '<=', $to))
                ->sum('amount')
            : 0.0;

        $products = Product::query()->orderBy('name')->get(['id', 'name', 'price', 'cost_price'])->keyBy('id');

        $ids = collect($sales->keys())
            ->merge($productPurchases->keys())
            ->merge($products->filter(fn (Product $p) => (float) $p->cost_price > Money::EPSILON)->keys())
            ->unique()->values();

        $rows = $ids->map(function ($id) use ($sales, $productPurchases, $products) {
            $product = $products->get((int) $id);
            $units = (float) ($sales->get($id)?->units ?? 0);
            $revenue = Money::round($sales->get($id)?->revenue ?? 0);
            $recorded = Money::round($productPurchases->get($id)?->total ?? 0);
            $unitCost = Money::round($product?->cost_price ?? 0);
            $usesUnitCost = $unitCost > Money::EPSILON;

            $cost = $usesUnitCost ? Money::round($units * $unitCost) : $recorded;
            $gross = Money::round($revenue - $cost);
            $status = $gross < -Money::EPSILON ? 'loss' : ($gross > Money::EPSILON ? 'profit' : 'flat');

            return [
                'id' => (int) $id,
                'name' => (string) ($product?->name ?? 'Product #'.$id),
                'units' => Money::round($units),
                'price' => Money::round($product?->price ?? 0),
                'revenue' => $revenue,
                'unit_cost' => $unitCost,
                'cost_source' => $usesUnitCost ? 'unit' : 'purchases',
                'recorded_purchases' => $recorded,
                'cost' => $cost,
                'gross' => $gross,
                'loss' => $gross < 0 ? Money::round(-$gross) : 0.0,
                'margin' => $revenue > Money::EPSILON ? round($gross / $revenue * 100, 1) : null,
                'status' => $status,
            ];
        })
            ->filter(fn (array $r) => $r['units'] > 0 || abs($r['revenue']) > Money::EPSILON || abs($r['recorded_purchases']) > Money::EPSILON || $r['unit_cost'] > Money::EPSILON)
            ->sortByDesc('revenue')->values()->all();

        if ($unassignedSales && ((float) $unassignedSales->units > 0 || abs((float) $unassignedSales->revenue) > Money::EPSILON)) {
            $unassignedRevenue = Money::round($unassignedSales->revenue);
            $rows[] = [
                'id' => 0,
                'name' => 'Unassigned sales',
                'units' => Money::round($unassignedSales->units),
                'price' => 0.0,
                'revenue' => $unassignedRevenue,
                'unit_cost' => 0.0,
                'cost_source' => 'none',
                'recorded_purchases' => 0.0,
                'cost' => 0.0,
                'gross' => $unassignedRevenue,
                'loss' => 0.0,
                'margin' => $unassignedRevenue > Money::EPSILON ? 100.0 : null,
                'status' => 'unassigned',
            ];
            $rows = collect($rows)->sortByDesc('revenue')->values()->all();
        }

        $sum = fn (string $key) => Money::round(array_sum(array_column($rows, $key)));
        $pool = $sum('gross');
        $pettyCash = $this->pettyCash->unpostedTotal($from, $to);
        $payroll = $this->payrollCost($from, $to);

        return [
            'rows' => $rows,
            'totals' => [
                'units' => $sum('units'),
                'revenue' => $sum('revenue'),
                'cost' => $sum('cost'),
                'gross' => $pool,
                'pool' => $pool,
                'loss_covered' => $sum('loss'),
                'recorded_purchases' => $sum('recorded_purchases'),
                'operating_expenses' => Money::round($operatingExpenses),
                'unassigned_cost' => Money::round($unassignedCost),
                'petty_cash' => $pettyCash,
                'payroll' => $payroll,
                'net_profit' => Money::round($pool - $operatingExpenses - $unassignedCost - $pettyCash - $payroll),
                'margin' => $sum('revenue') > Money::EPSILON ? round($pool / $sum('revenue') * 100, 1) : null,
            ],
            'capital' => $this->capitalPosition(),
            'products' => $products,
            'missing_cost' => $rows ? count(array_filter($rows, fn (array $r) => $r['cost_source'] === 'purchases')) : 0,
        ];
    }

    /** Employer payroll cost approved or paid in the period. */
    private function payrollCost(?string $from, ?string $to): float
    {
        if (! Schema::hasTable('finance_payroll_periods')) {
            return 0.0;
        }

        return Money::round(DB::table('finance_payroll_periods')
            ->whereIn('status', ['approved', 'paid'])
            ->when($from, fn ($q) => $q->where('period_month', '>=', $from))
            ->when($to, fn ($q) => $q->where('period_month', '<=', $to))
            ->sum('employer_cost'));
    }

    /** @return array{owner_capital: float, credit: float, total: float, loans_repaid: float} */
    public function capitalPosition(): array
    {
        if (! Schema::hasTable('finance_capital_entries')
            || ! Schema::hasColumn('finance_capital_entries', 'status')
            || ! Schema::hasColumn('finance_capital_entries', 'movement_type')) {
            return ['owner_capital' => 0.0, 'credit' => 0.0, 'total' => 0.0, 'loans_repaid' => 0.0];
        }

        $row = DB::table('finance_capital_entries')
            ->whereIn('status', ['posted', 'legacy'])
            ->selectRaw("
                COALESCE(SUM(CASE WHEN movement_type = 'contribution' THEN amount ELSE 0 END), 0) AS contributions,
                COALESCE(SUM(CASE WHEN movement_type = 'withdrawal' THEN amount ELSE 0 END), 0) AS withdrawals,
                COALESCE(SUM(CASE WHEN movement_type = 'loan' OR is_loan = 1 THEN amount ELSE 0 END), 0) AS loans
            ")->first();

        $repaid = Schema::hasTable('finance_loan_repayments') ? (float) DB::table('finance_loan_repayments')->sum('amount') : 0.0;
        $owner = Money::round((float) $row->contributions - (float) $row->withdrawals);
        $credit = Money::round((float) $row->loans - $repaid);

        return [
            'owner_capital' => $owner,
            'credit' => $credit,
            'total' => Money::round($owner + $credit),
            'loans_repaid' => Money::round($repaid),
        ];
    }

    /** @param array<int|string,float|int|string|null> $costs product id => unit cost */
    public function updateCosts(array $costs): void
    {
        foreach ($costs as $id => $value) {
            $product = Product::find((int) $id);
            if (! $product) {
                continue;
            }
            $cost = Money::round(max(0, (float) $value));
            $before = Money::round($product->cost_price);
            if (Money::equals($before, $cost)) {
                continue;
            }
            $product->update(['cost_price' => $cost]);
            if (Schema::hasTable('finance_audit_logs')) {
                Audit::log('product.cost_price', $product, "Unit cost for {$product->name}: ".Money::format($before).' -> '.Money::format($cost),
                    ['product_id' => $product->id, 'from' => $before, 'to' => $cost]);
            }
        }
    }
}
