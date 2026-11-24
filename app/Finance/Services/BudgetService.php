<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\Bill;
use App\Finance\Models\Budget;
use App\Finance\Models\BudgetLine;
use App\Finance\Models\BudgetRequest;
use App\Finance\Models\BudgetRevision;
use App\Finance\Models\GlAccount;
use App\Finance\Models\Invoice;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\PayrollPeriod;
use App\Finance\Models\RecurringExpense;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;
use App\Finance\Support\Numbering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Budgets, revisions, variance, burn rate, cash forecast, inbound budget requests (blueprint p.14). */
class BudgetService
{
    public function __construct(private LedgerService $ledger, private ApprovalService $approvals, private MoneyService $money)
    {
    }

    /**
     * @param  list<array{gl_account_id:int, annual?:float, months?:list<float>}>  $lines
     */
    public function save(array $data, array $lines, ?Budget $b = null): Budget
    {
        if ($b && ! in_array($b->status, ['draft', 'returned'], true)) {
            throw new FinanceException('Approved budgets change through revisions, not edits.');
        }
        $rows = [];
        foreach ($lines as $l) {
            if (empty($l['gl_account_id'])) {
                continue;
            }
            $months = array_map(fn ($v) => Money::round($v), array_pad(array_slice((array) ($l['months'] ?? []), 0, 12), 12, 0));
            if (array_sum($months) == 0 && ! empty($l['annual'])) {
                $each = floor((float) $l['annual'] / 12 * 100) / 100;
                $months = array_fill(0, 12, $each);
                $months[11] = Money::round((float) $l['annual'] - $each * 11);
            }
            if (array_sum($months) <= 0) {
                continue;
            }
            $rows[(int) $l['gl_account_id']] = $months;
        }
        if (! $rows) {
            throw new FinanceException('Add at least one account with a budget amount.');
        }

        return DB::transaction(function () use ($data, $rows, $b) {
            $isNew = ! $b;
            $b ??= new Budget(['created_by' => auth()->id(), 'status' => 'draft']);
            $version = $isNew ? (int) Budget::where('fiscal_year', $data['fiscal_year'])
                ->where('finance_department_id', $data['finance_department_id'] ?? null)->max('version') + 1 : $b->version;
            $b->fill([
                'name' => $data['name'], 'fiscal_year' => $data['fiscal_year'], 'finance_department_id' => $data['finance_department_id'] ?? null,
                'notes' => $data['notes'] ?? null, 'version' => max(1, $version),
                'total' => Money::round(array_sum(array_map('array_sum', $rows))),
            ])->save();
            $b->lines()->delete();
            foreach ($rows as $acc => $months) {
                BudgetLine::create(['budget_id' => $b->id, 'gl_account_id' => $acc, 'months' => $months, 'annual_amount' => Money::round(array_sum($months))]);
            }
            Audit::log('budget.saved', $b, "Budget {$b->name} FY{$b->fiscal_year} saved · ".Money::format($b->total));

            return $b;
        });
    }

    public function submit(Budget $b): void
    {
        if (! in_array($b->status, ['draft', 'returned'], true)) {
            throw new FinanceException('This budget has already been submitted.');
        }
        $this->approvals->submit($b, (float) $b->total);
    }

    public function budgetApproved(Budget $b, Approval $a): void
    {
        Budget::where('id', '!=', $b->id)->where('fiscal_year', $b->fiscal_year)
            ->where('finance_department_id', $b->finance_department_id)->where('status', 'approved')
            ->update(['status' => 'superseded']);
        $b->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now()]);
    }

    public function requestRevision(Budget $b, array $data): BudgetRevision
    {
        if ($b->status !== 'approved') {
            throw new FinanceException('Revisions can only be requested on the approved budget.');
        }
        $r = BudgetRevision::create([
            'budget_id' => $b->id, 'gl_account_id' => $data['gl_account_id'], 'month' => $data['month'] ?? null ?: null,
            'change_amount' => Money::round($data['change_amount']), 'reason' => $data['reason'], 'status' => 'draft',
            'requested_by' => auth()->id(),
        ]);
        $this->approvals->submit($r, abs((float) $r->change_amount));

        return $r->fresh();
    }

    public function revisionApproved(BudgetRevision $r, Approval $a): void
    {
        $line = BudgetLine::firstOrCreate(
            ['budget_id' => $r->budget_id, 'gl_account_id' => $r->gl_account_id],
            ['months' => array_fill(0, 12, 0), 'annual_amount' => 0]
        );
        $months = array_map('floatval', $line->months ?? array_fill(0, 12, 0));
        $change = (float) $r->change_amount;
        if ($r->month) {
            $months[$r->month - 1] = Money::round($months[$r->month - 1] + $change);
        } else {
            $from = FinanceSettings::fiscalMonthOf(today()) - 1;
            $span = 12 - $from;
            $each = floor($change / $span * 100) / 100;
            for ($i = $from; $i < 12; $i++) {
                $months[$i] = Money::round($months[$i] + ($i === 11 ? $change - $each * ($span - 1) : $each));
            }
        }
        if (min($months) < -Money::EPSILON) {
            throw new FinanceException('This revision would make a month negative.');
        }
        $line->update(['months' => $months, 'annual_amount' => Money::round(array_sum($months))]);
        $r->budget->update(['total' => Money::round($r->budget->lines()->sum('annual_amount'))]);
        $r->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now()]);
    }

    /** Budget requests arriving from other systems (Digital Marketing etc.). */
    public function receiveRequest(array $data): BudgetRequest
    {
        $existing = BudgetRequest::where('source_system', $data['source_system'])->where('source_reference', $data['source_reference'] ?? '')->first();
        if ($existing && ! in_array($existing->status, ['returned'], true) && ! empty($data['source_reference'])) {
            return $existing; // idempotent re-submission
        }

        return DB::transaction(function () use ($data, $existing) {
            $req = $existing ?? new BudgetRequest(['number' => Numbering::next('BRQ')]);
            $req->fill([
                'source_system' => $data['source_system'], 'source_reference' => $data['source_reference'] ?? null,
                'finance_department_id' => $data['finance_department_id'] ?? null, 'title' => $data['title'],
                'amount' => Money::round($data['amount']), 'needed_by' => $data['needed_by'] ?? null, 'purpose' => $data['purpose'] ?? null,
                'requested_by_name' => $data['requested_by_name'] ?? null,
                'gl_account_id' => $data['gl_account_id'] ?? ($data['source_system'] === 'digital_marketing' ? \App\Finance\Support\Accounts::id('marketing_expense') : null),
                'status' => 'draft',
            ])->save();
            $this->approvals->submit($req, (float) $req->amount);
            Audit::log('budget_request.received', $req, "Budget request {$req->number} from {$req->source_system}: ".Money::format($req->amount));

            return $req->fresh();
        });
    }

    public function requestApproved(BudgetRequest $r, Approval $a): void
    {
        $r->update(['status' => 'approved', 'decided_by' => $a->decided_by, 'decided_at' => now(), 'decision_note' => $a->comment]);
    }

    /**
     * Actual vs budget per account for a fiscal year (and department).
     *
     * @return array{rows:list<array>, totals:array, month:int}
     */
    public function variance(int $year, ?int $departmentId = null, ?int $budgetId = null): array
    {
        $budget = $budgetId ? Budget::with('lines.account')->find($budgetId)
            : Budget::with('lines.account')->where('fiscal_year', $year)->where('finance_department_id', $departmentId)->where('status', 'approved')->latest('version')->first();
        [$start, $end] = FinanceSettings::fiscalYearRange($year);
        $monthNow = today()->between($start, $end) ? FinanceSettings::fiscalMonthOf(today()) : (today()->gt($end) ? 12 : 0);

        $accountIds = $budget ? $budget->lines->pluck('gl_account_id')->all() : [];
        $actual = $this->ledger->movements($start->toDateString(), $end->toDateString(), $accountIds ?: null, $departmentId, true);
        $accounts = GlAccount::whereIn('id', array_unique(array_merge($accountIds, array_keys($actual))))
            ->whereIn('type', ['expense', 'revenue'])->get()->keyBy('id');

        $rows = [];
        $lines = $budget ? $budget->lines->keyBy('gl_account_id') : collect();
        foreach ($accounts as $id => $acc) {
            $line = $lines[$id] ?? null;
            $act = $acc->type === 'revenue' ? -($actual[$id] ?? 0) : ($actual[$id] ?? 0);
            $annual = (float) ($line?->annual_amount ?? 0);
            $ytdBudget = $line ? $line->toMonth($monthNow) : 0;
            $rows[] = [
                'account' => $acc, 'annual' => $annual, 'ytd_budget' => $ytdBudget, 'actual' => Money::round($act),
                'variance' => Money::round($ytdBudget - $act), 'used_pct' => $annual > 0 ? round($act / $annual * 100, 1) : null,
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a['account']->code, $b['account']->code));
        $exp = array_filter($rows, fn ($r) => $r['account']->type === 'expense');

        return [
            'budget' => $budget,
            'rows' => $rows,
            'month' => $monthNow,
            'totals' => [
                'annual' => Money::round(array_sum(array_column($exp, 'annual'))),
                'ytd_budget' => Money::round(array_sum(array_column($exp, 'ytd_budget'))),
                'actual' => Money::round(array_sum(array_column($exp, 'actual'))),
            ],
        ];
    }

    /** Average monthly spend over the last 3 full months and months of cash left. */
    public function burnRate(): array
    {
        $from = today()->subMonthsNoOverflow(3)->startOfMonth();
        $to = today()->subMonthNoOverflow()->endOfMonth();
        $expenseIds = GlAccount::where('type', 'expense')->pluck('id')->all();
        $spent = array_sum($this->ledger->movements($from->toDateString(), $to->toDateString(), $expenseIds));
        $monthly = Money::round($spent / 3);
        $cash = $this->cashTotal();

        return ['monthly' => $monthly, 'cash' => $cash, 'runway_months' => $monthly > 0 ? round($cash / $monthly, 1) : null];
    }

    /**
     * Six-month cash forecast from known items: open invoices by due date,
     * approved bills by due date, recurring expenses and average net payroll.
     */
    public function cashForecast(int $months = 6): array
    {
        $cash = $this->cashTotal();
        $avgPayroll = (float) PayrollPeriod::whereIn('status', ['approved', 'paid'])->latest('period_month')->take(3)->avg('net_pay');
        $out = [];
        $running = $cash;
        for ($i = 0; $i < $months; $i++) {
            $s = today()->startOfMonth()->addMonthsNoOverflow($i);
            $e = $s->copy()->endOfMonth();
            $first = $i === 0;
            $inflow = (float) Invoice::whereIn('status', Invoice::OPEN_STATUSES)
                ->when($first, fn ($q) => $q->whereDate('due_date', '<=', $e), fn ($q) => $q->whereBetween('due_date', [$s, $e]))
                ->get()->sum(fn ($inv) => $inv->balance());
            $bills = (float) Bill::whereIn('status', Bill::OPEN_STATUSES)
                ->when($first, fn ($q) => $q->whereDate('due_date', '<=', $e), fn ($q) => $q->whereBetween('due_date', [$s, $e]))
                ->get()->sum(fn ($b) => $b->balance());
            $recurring = 0.0;
            foreach (RecurringExpense::where('is_active', true)->get() as $r) {
                $d = Carbon::parse($r->next_due_on);
                $guard = 0;
                while ($d->lte($e) && $guard++ < 60) {
                    if ($d->gte($s) || $first) {
                        $recurring += (float) $r->amount;
                    }
                    $d = $r->nextDateAfter($d);
                }
            }
            $outflow = $bills + $recurring + $avgPayroll;
            $running += $inflow - $outflow;
            $out[] = ['month' => $s->format('M Y'), 'inflow' => Money::round($inflow), 'bills' => Money::round($bills),
                'recurring' => Money::round($recurring), 'payroll' => Money::round($avgPayroll), 'outflow' => Money::round($outflow),
                'closing' => Money::round($running)];
        }

        return ['opening' => $cash, 'months' => $out];
    }

    public function cashTotal(): float
    {
        return Money::round(MoneyAccount::whereNotNull('gl_account_id')->get()->sum(fn ($a) => $this->money->balance($a)));
    }
}
