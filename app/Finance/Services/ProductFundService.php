<?php

namespace App\Finance\Services;

use App\Finance\Support\Audit;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Product funds. Each product can set aside a percentage of every sale. Purchases tied to the
 * product (its accounts and the assets that serve it) are paid from that fund first; when the
 * fund is not enough, the shortfall is what the owner must top up from capital.
 *
 * The fund is a calculation over invoices and expenses (nothing is moved or posted), so it can
 * never disagree with the ledger and changing a percentage re-states the whole history.
 */
class ProductFundService
{
    private const KEY = 'product_fund_percents';

    /** @return array<int,float> product id => percent */
    public function percents(): array
    {
        $raw = json_decode((string) FinanceSettings::get(self::KEY, '{}'), true);

        return collect(is_array($raw) ? $raw : [])->mapWithKeys(fn ($v, $k) => [(int) $k => (float) $v])->all();
    }

    public function setPercent(int $productId, float $percent): void
    {
        $percent = max(0, min(100, round($percent, 2)));
        $all = $this->percents();
        $before = $all[$productId] ?? 0.0;
        if ($percent > 0) {
            $all[$productId] = $percent;
        } else {
            unset($all[$productId]);
        }
        FinanceSettings::set(self::KEY, json_encode($all, JSON_FORCE_OBJECT));

        $name = (string) DB::table('products')->where('id', $productId)->value('name');
        Audit::log('product_fund.percent', null, "Product fund for {$name}: {$before}% -> {$percent}%", ['product_id' => $productId, 'from' => $before, 'to' => $percent]);
    }

    /**
     * One row per product that has sales, purchases or a percentage.
     *
     * @return array{rows: array<int,array<string,mixed>>, general_costs: float, totals: array<string,float>}
     */
    public function overview(?string $from = null, ?string $to = null): array
    {
        $revenue = DB::table('finance_document_lines as d')
            ->join('finance_invoices as i', fn ($j) => $j->on('i.id', '=', 'd.document_id')->where('d.document_type', '=', 'invoice'))
            ->whereNotNull('d.product_id')
            ->whereNotIn('i.status', ['draft', 'void', 'cancelled'])
            ->when($from, fn ($q) => $q->where('i.issue_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('i.issue_date', '<=', $to))
            ->groupBy('d.product_id')
            ->selectRaw('d.product_id, SUM(d.line_total) as total, COUNT(DISTINCT i.id) as sales')
            ->get()->keyBy('product_id');

        $expenses = DB::table('finance_expenses')
            ->whereNotIn('status', ['void', 'rejected', 'cancelled', 'draft'])
            ->when($from, fn ($q) => $q->where('spent_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('spent_at', '<=', $to));
        $costs = (clone $expenses)->whereNotNull('product_id')->groupBy('product_id')
            ->selectRaw('product_id, SUM(amount) as total, COUNT(*) as n')->get()->keyBy('product_id');
        $general = (float) (clone $expenses)->whereNull('product_id')->sum('amount');

        $percents = $this->percents();
        $ids = collect(array_keys($percents))->merge($revenue->keys())->merge($costs->keys())->unique()->values();
        $names = DB::table('products')->whereIn('id', $ids)->pluck('name', 'id');

        $rows = $ids->map(function ($id) use ($revenue, $costs, $percents, $names) {
            $rev = (float) ($revenue[$id]->total ?? 0);
            $cost = (float) ($costs[$id]->total ?? 0);
            $pct = (float) ($percents[$id] ?? 0);
            $set = Money::round($rev * $pct / 100);
            $fund = Money::round($set - $cost);

            return [
                'id' => (int) $id,
                'name' => (string) ($names[$id] ?? 'Product #'.$id),
                'percent' => $pct,
                'sales' => (int) ($revenue[$id]->sales ?? 0),
                'revenue' => Money::round($rev),
                'set_aside' => $set,
                'costs' => Money::round($cost),
                'purchases' => (int) ($costs[$id]->n ?? 0),
                'fund' => $fund,                          // what is left in the fund (negative = overspent)
                'topup' => $fund < 0 ? Money::round(-$fund) : 0.0,   // owner capital needed
                'profit' => Money::round($rev - $cost),
            ];
        })->sortByDesc('revenue')->values()->all();

        $sum = fn (string $k) => Money::round(array_sum(array_column($rows, $k)));

        return [
            'rows' => $rows,
            'general_costs' => Money::round($general),
            'totals' => ['revenue' => $sum('revenue'), 'set_aside' => $sum('set_aside'), 'costs' => $sum('costs'),
                'fund' => $sum('fund'), 'topup' => $sum('topup'), 'profit' => $sum('profit')],
        ];
    }
}
