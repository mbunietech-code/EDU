<?php

namespace App\Finance\Services;

use App\Finance\Models\PettyCashItem;
use App\Finance\Models\PettyCashPeriod;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly petty cash for small daily costs (luku, bando, transport, office).
 *
 * Each month carries what was left, adds a top-up (from profit, capital or the
 * previous balance) and lists the spending. The balance is always
 * carried + top-up - spent, so the office can see what is left without
 * rebuilding a spreadsheet.
 */
class PettyCashService
{
    public const CATEGORIES = ['Luku', 'Bando', 'Usafiri', 'Ofisi', 'Chakula', 'Mengineyo'];
    public const SOURCES = ['carry' => 'Balance carried', 'profit' => 'Profit', 'capital' => 'Capital', 'owner' => 'Owner'];
    public const TARGET_KEY = 'petty_cash_target';
    public const DEFAULT_TARGET = 50000;

    public function target(): float
    {
        return Money::round((float) FinanceSettings::get(self::TARGET_KEY, (string) self::DEFAULT_TARGET));
    }

    public function setTarget(float $target): void
    {
        FinanceSettings::set(self::TARGET_KEY, (string) Money::round(max(0, $target)));
    }

    /**
     * Every month, oldest first, with the running balance.
     *
     * @return list<array{period:PettyCashPeriod, month:string, carried:float, float:float, spent:float, remaining:float, items:int}>
     */
    public function months(): array
    {
        if (! Schema::hasTable('finance_petty_cash_periods')) {
            return [];
        }

        $periods = PettyCashPeriod::query()->orderBy('month')->get();
        $spent = Schema::hasTable('finance_petty_cash_items')
            ? PettyCashItem::query()->selectRaw('period_id, SUM(amount) as total')->groupBy('period_id')->pluck('total', 'period_id')
            : collect();
        $counts = Schema::hasTable('finance_petty_cash_items')
            ? PettyCashItem::query()->selectRaw('period_id, COUNT(*) as n')->groupBy('period_id')->pluck('n', 'period_id')
            : collect();

        $carried = 0.0;
        $rows = [];
        foreach ($periods as $period) {
            $spentForMonth = Money::round($spent[$period->id] ?? 0);
            $float = Money::round($carried + (float) $period->top_up_amount);
            $remaining = Money::round($float - $spentForMonth);
            $rows[] = [
                'period' => $period,
                'month' => $period->month->toDateString(),
                'carried' => $carried,
                'float' => $float,
                'spent' => $spentForMonth,
                'remaining' => $remaining,
                'items' => (int) ($counts[$period->id] ?? 0),
            ];
            $carried = $remaining;
        }

        return $rows;
    }

    /**
     * @return array{month:string, month_label:string, period:?PettyCashPeriod, carried:float, float:float, spent:float, remaining:float, suggested_top_up:float, rows:array, items:\Illuminate\Support\Collection<int,PettyCashItem>, target:float}
     */
    public function overview(?string $month = null): array
    {
        $monthDate = $this->monthDate($month);

        if (! Schema::hasTable('finance_petty_cash_periods')) {
            $target = $this->target();

            return [
                'month' => $monthDate,
                'month_label' => $monthDate->format('F Y'),
                'period' => null,
                'carried' => 0.0,
                'float' => 0.0,
                'spent' => 0.0,
                'remaining' => 0.0,
                'suggested_top_up' => $target,
                'rows' => [],
                'items' => collect(),
                'target' => $target,
            ];
        }

        $rows = $this->months();
        $period = PettyCashPeriod::query()->whereDate('month', $monthDate)->first();

        $carried = 0.0;
        $current = null;
        foreach ($rows as $row) {
            if (Carbon::parse($row['month'])->lt($monthDate)) {
                $carried = $row['remaining'];
            }
            if (Carbon::parse($row['month'])->equalTo($monthDate)) {
                $current = $row;
            }
        }

        $target = Money::round((float) ($period?->target_amount ?? $this->target()));
        $suggestedTopUp = Money::round(max(0, $target - $carried));

        return [
            'month' => $monthDate,
            'month_label' => $monthDate->format('F Y'),
            'period' => $period,
            'carried' => $carried,
            'float' => $current['float'] ?? Money::round($carried + ($period?->top_up_amount ?? 0)),
            'spent' => $current['spent'] ?? 0.0,
            'remaining' => $current['remaining'] ?? $carried,
            'suggested_top_up' => $suggestedTopUp,
            'rows' => $rows,
            'items' => $period ? $period->items()->get() : collect(),
            'target' => $target,
        ];
    }

    /** @param array{target_amount:float|int|string, top_up_amount:float|int|string, source:string, notes?:?string} $data */
    public function saveMonth(string $month, array $data): PettyCashPeriod
    {
        $monthDate = $this->monthDate($month);
        $target = Money::round(max(0, (float) $data['target_amount']));
        $topUp = Money::round(max(0, (float) $data['top_up_amount']));
        $source = array_key_exists($data['source'] ?? 'carry', self::SOURCES) ? $data['source'] : 'carry';

        $period = PettyCashPeriod::updateOrCreate(
            ['month' => $monthDate->toDateString()],
            [
                'target_amount' => $target,
                'top_up_amount' => $topUp,
                'source' => $source,
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]
        );

        if ($target > 0) {
            $this->setTarget($target);
        }

        Audit::log('petty_cash.month', $period, 'Petty cash '.$monthDate->format('F Y').': top-up '.Money::format($topUp).' from '.self::SOURCES[$source],
            ['month' => $period->month->toDateString(), 'target' => $target, 'top_up' => $topUp, 'source' => $source]);

        return $period;
    }

    /** @param array{spent_at:string, category:string, description?:?string, amount:float|int|string} $data */
    public function addItem(PettyCashPeriod $period, array $data): PettyCashItem
    {
        $date = Carbon::parse($data['spent_at']);
        $start = $period->month->copy()->startOfMonth();
        $end = $period->month->copy()->endOfMonth();
        if ($date->lt($start) || $date->gt($end)) {
            throw new FinanceException('The spending date must be inside '.$start->format('F Y').'.');
        }

        $amount = Money::round((float) $data['amount']);
        if ($amount <= 0) {
            throw new FinanceException('Enter an amount greater than zero.');
        }

        $category = trim((string) $data['category']);
        if ($category === '') {
            throw new FinanceException('Choose a category.');
        }

        $item = PettyCashItem::create([
            'period_id' => $period->id,
            'spent_at' => $date->toDateString(),
            'category' => mb_substr($category, 0, 60),
            'description' => $data['description'] ?? null,
            'amount' => $amount,
            'created_by' => auth()->id(),
        ]);

        Audit::log('petty_cash.item', $item, 'Petty cash '.$date->format('d M Y').': '.$category.' '.Money::format($amount),
            ['period_id' => $period->id, 'category' => $category, 'amount' => $amount]);

        return $item;
    }

    public function deleteItem(PettyCashItem $item): void
    {
        Audit::log('petty_cash.item.deleted', $item, 'Petty cash item removed: '.$item->category.' '.Money::format($item->amount),
            ['period_id' => $item->period_id, 'amount' => (float) $item->amount]);
        $item->delete();
    }

    /**
     * Petty cash spending that is not yet an expense in the ledger. The
     * business model subtracts it so net profit is not overstated.
     */
    public function unpostedTotal(?string $from = null, ?string $to = null): float
    {
        if (! Schema::hasTable('finance_petty_cash_items')) {
            return 0.0;
        }

        return Money::round(DB::table('finance_petty_cash_items')
            ->whereNull('expense_id')
            ->when($from, fn ($q) => $q->where('spent_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('spent_at', '<=', $to))
            ->sum('amount'));
    }

    /** @return array<string,string> month => label, recent months for the selector */
    public function monthOptions(): array
    {
        $out = [];
        $cursor = today()->startOfMonth();
        for ($i = 0; $i < 15; $i++) {
            $out[$cursor->toDateString()] = $cursor->format('F Y');
            $cursor = $cursor->copy()->subMonthNoOverflow();
        }

        return $out;
    }

    public function monthDate(?string $month): Carbon
    {
        try {
            $date = $month ? Carbon::parse($month) : today();

            return $date->startOfMonth();
        } catch (\Throwable) {
            return today()->startOfMonth();
        }
    }
}
