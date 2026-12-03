<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\PayrollItem;
use App\Finance\Models\PayrollPeriod;
use App\Finance\Models\StatutoryReturn;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Payroll boundary (blueprint p.13, p.21):
 *   HR prepares and submits the run (status "submitted"); HR never releases money.
 *   Finance reviews → approves (accrual posted) → authorises payout (payment posted).
 */
class PayrollService
{
    public const SUMS = ['basic_pay', 'allowances', 'overtime_pay', 'bonus_pay', 'gross_pay', 'tax_amount', 'pension_amount',
        'insurance_amount', 'loan_deduction', 'other_deduction', 'total_deductions', 'net_pay', 'nssf_employer', 'sdl_amount', 'wcf_amount'];

    public function __construct(private LedgerService $ledger, private ApprovalService $approvals, private MoneyService $money)
    {
    }

    /**
     * Receives an HR-approved payroll run (from the HR system API or an HR export file).
     *
     * @param  array{period_month:string, name?:string, hr_reference?:string, notes?:string, items:list<array>}  $payload
     */
    public function receiveFromHr(array $payload, ?int $submittedBy = null): PayrollPeriod
    {
        $month = Carbon::parse($payload['period_month'])->startOfMonth();
        $existing = PayrollPeriod::whereDate('period_month', $month->toDateString())->first();
        if ($existing && ! in_array($existing->status, ['draft', 'returned', 'hr_approved'], true)) {
            throw new FinanceException("Payroll for {$month->format('F Y')} is already with Finance ({$existing->statusLabel()}).");
        }
        $items = $payload['items'] ?? [];
        if (! $items) {
            throw new FinanceException('The payroll run has no staff lines.');
        }

        return DB::transaction(function () use ($payload, $month, $existing, $items, $submittedBy) {
            $period = $existing ?? new PayrollPeriod(['period_month' => $month->toDateString(), 'created_by' => $submittedBy]);
            $period->fill([
                'name' => $payload['name'] ?? 'Payroll '.$month->format('F Y'),
                'status' => 'submitted',
                'hr_reference' => $payload['hr_reference'] ?? null,
                'hr_submitted_by' => $submittedBy,
                'hr_submitted_at' => now(),
                'notes' => $payload['notes'] ?? null,
                'return_reason' => null,
                'prepared_at' => now(),
            ])->save();
            $period->items()->delete();
            // Link a line to finance_staff only when that person exists here; otherwise keep number and name.
            $known = DB::table('finance_staff')->whereIn('id', collect($items)->pluck('finance_staff_id')->filter()->all())->pluck('id')->map(fn ($v) => (int) $v)->all();
            foreach ($items as $row) {
                $clean = ['finance_payroll_period_id' => $period->id];
                foreach (['finance_staff_id', 'staff_number', 'staff_name', 'department_name', 'position_name', 'payment_channel', 'bank_name', 'bank_account_number', 'mobile_money'] as $k) {
                    $clean[$k] = $row[$k] ?? null;
                }
                if ($clean['finance_staff_id'] !== null && ! in_array((int) $clean['finance_staff_id'], $known, true)) {
                    $clean['finance_staff_id'] = null;
                }
                if (empty($clean['staff_name'])) {
                    throw new FinanceException('Every payroll line needs a staff name.');
                }
                foreach (array_merge(self::SUMS, ['taxable_pay', 'employer_cost']) as $k) {
                    $clean[$k] = Money::round($row[$k] ?? 0);
                }
                PayrollItem::create($clean);
            }
            $this->recalculate($period);
            Audit::log('payroll.received', $period, "Payroll {$period->name} received from HR · net ".Money::format($period->net_pay));

            return $period->fresh();
        });
    }

    /** Totals are always recomputed from the lines, never trusted from the header. */
    public function recalculate(PayrollPeriod $p): void
    {
        $items = $p->items()->get();
        $sum = fn ($k) => Money::round($items->sum(fn ($i) => (float) $i->{$k}));
        $p->update([
            'staff_count' => $items->count(),
            'basic_pay' => $sum('basic_pay'), 'total_allowances' => $sum('allowances'), 'overtime_pay' => $sum('overtime_pay'),
            'bonus_pay' => $sum('bonus_pay'), 'gross_pay' => $sum('gross_pay'), 'taxable_pay' => $sum('taxable_pay'),
            'tax_amount' => $sum('tax_amount'), 'pension_amount' => $sum('pension_amount'), 'insurance_amount' => $sum('insurance_amount'),
            'loan_deductions' => $sum('loan_deduction'), 'other_deductions' => $sum('other_deduction'),
            'total_deductions' => $sum('total_deductions'), 'net_pay' => $sum('net_pay'),
            'nssf_employer' => $sum('nssf_employer'), 'sdl_amount' => $sum('sdl_amount'), 'wcf_amount' => $sum('wcf_amount'),
            'employer_cost' => Money::round($sum('gross_pay') + $sum('nssf_employer') + $sum('sdl_amount') + $sum('wcf_amount')),
        ]);
    }

    /** @return list<string> problems found; empty = consistent */
    public function check(PayrollPeriod $p): array
    {
        $issues = [];
        foreach ($p->items as $i) {
            $gross = (float) $i->basic_pay + (float) $i->allowances + (float) $i->overtime_pay + (float) $i->bonus_pay;
            $ded = (float) $i->tax_amount + (float) $i->pension_amount + (float) $i->insurance_amount + (float) $i->loan_deduction + (float) $i->other_deduction;
            if (! Money::equals($gross, (float) $i->gross_pay)) {
                $issues[] = "{$i->staff_name}: gross pay ".Money::format($i->gross_pay).' does not equal basic + allowances + overtime + bonus ('.Money::format($gross).').';
            }
            if (! Money::equals($ded, (float) $i->total_deductions)) {
                $issues[] = "{$i->staff_name}: total deductions do not add up.";
            }
            if (! Money::equals((float) $i->gross_pay - (float) $i->total_deductions, (float) $i->net_pay)) {
                $issues[] = "{$i->staff_name}: net pay is not gross minus deductions.";
            }
            if ((float) $i->net_pay < 0) {
                $issues[] = "{$i->staff_name}: net pay is negative.";
            }
            if (! $i->bank_account_number && ! $i->mobile_money) {
                $issues[] = "{$i->staff_name}: no bank account or mobile money number to pay to.";
            }
        }

        return $issues;
    }

    public function review(PayrollPeriod $p): void
    {
        if ($p->status !== 'submitted') {
            throw new FinanceException('Only payroll submitted by HR can be reviewed.');
        }
        $this->recalculate($p);
        if ($issues = $this->check($p->fresh('items'))) {
            throw new FinanceException('Fix with HR before approval: '.implode(' ', array_slice($issues, 0, 3)).(count($issues) > 3 ? ' (+'.(count($issues) - 3).' more)' : ''));
        }
        $p->update(['status' => 'reviewed', 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);
        Audit::log('payroll.reviewed', $p, "Payroll {$p->name} reviewed by Finance");
    }

    public function returnToHr(PayrollPeriod $p, string $reason): void
    {
        if (! in_array($p->status, ['submitted', 'reviewed'], true)) {
            throw new FinanceException('This payroll can no longer be returned.');
        }
        $p->update(['status' => 'returned', 'return_reason' => $reason]);
        Audit::log('payroll.returned', $p, "Payroll {$p->name} returned to HR: {$reason}");
    }

    public function submitForApproval(PayrollPeriod $p): void
    {
        if ($p->status !== 'reviewed') {
            throw new FinanceException('Review the payroll before sending it for approval.');
        }
        $this->approvals->submit($p, (float) $p->employer_cost);
    }

    /** Approval handler: post the payroll accrual and open the statutory returns. */
    public function approved(PayrollPeriod $p, Approval $a): void
    {
        $date = $p->period_month->copy()->endOfMonth()->toDateString();
        $otherDed = Money::round((float) $p->insurance_amount + (float) $p->loan_deductions + (float) $p->other_deductions);
        $je = $this->ledger->post([
            'date' => $date, 'memo' => 'Payroll accrual '.$p->name, 'source_type' => 'payroll', 'source_id' => $p->id,
            'reference' => $p->hr_reference, 'approved_by' => $a->decided_by,
        ], [
            ['account' => Accounts::id('salaries_expense'), 'debit' => (float) $p->gross_pay, 'description' => 'Gross pay'],
            ['account' => Accounts::id('payroll_employer_expense'), 'debit' => $p->employerStatutory(), 'description' => 'Employer NSSF, SDL, WCF'],
            ['account' => Accounts::id('paye_payable'), 'credit' => (float) $p->tax_amount, 'description' => 'PAYE'],
            ['account' => Accounts::id('nssf_payable'), 'credit' => Money::round((float) $p->pension_amount + (float) $p->nssf_employer), 'description' => 'NSSF employee + employer'],
            ['account' => Accounts::id('sdl_payable'), 'credit' => (float) $p->sdl_amount, 'description' => 'SDL'],
            ['account' => Accounts::id('wcf_payable'), 'credit' => (float) $p->wcf_amount, 'description' => 'WCF'],
            ['account' => Accounts::id('payroll_deductions'), 'credit' => $otherDed, 'description' => 'Insurance, loans and other deductions'],
            ['account' => Accounts::id('payroll_payable'), 'credit' => (float) $p->net_pay, 'description' => 'Net salaries payable'],
        ]);
        $p->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now(), 'journal_entry_id' => $je->id]);

        $returns = [
            'paye' => ['TRA', (float) $p->tax_amount],
            'sdl' => ['TRA', (float) $p->sdl_amount],
            'nssf' => ['NSSF', Money::round((float) $p->pension_amount + (float) $p->nssf_employer)],
            'wcf' => ['WCF', (float) $p->wcf_amount],
        ];
        foreach ($returns as $type => [$authority, $amount]) {
            if ($amount <= 0) {
                continue;
            }
            StatutoryReturn::updateOrCreate(
                ['finance_payroll_period_id' => $p->id, 'type' => $type],
                ['authority' => $authority, 'amount' => $amount, 'due_date' => $this->dueDate($type, $p->period_month)->toDateString(), 'status' => 'pending']
            );
        }
    }

    /** Releases net pay. Records the payout; the bank/mobile transfer itself is done outside the local build. */
    public function pay(PayrollPeriod $p, int $moneyAccountId, string $date, ?string $reference): void
    {
        if ($p->status !== 'approved') {
            throw new FinanceException('Only approved payroll can be paid.');
        }
        if ((int) $p->hr_submitted_by && (int) $p->hr_submitted_by === (int) auth()->id()) {
            throw new FinanceException('HR submitters cannot release payroll payments.');
        }
        $bank = MoneyAccount::findOrFail($moneyAccountId);
        $this->money->assertLinked($bank);
        if ($this->money->balance($bank) + Money::EPSILON < (float) $p->net_pay) {
            throw new FinanceException('Not enough money in '.$bank->name.' (balance '.Money::format($this->money->balance($bank)).') for net pay of '.Money::format($p->net_pay).'.');
        }
        $je = $this->ledger->post([
            'date' => $date, 'memo' => 'Salary payout '.$p->name, 'source_type' => 'payroll_payment', 'source_id' => $p->id, 'reference' => $reference,
        ], [
            ['account' => Accounts::id('payroll_payable'), 'debit' => (float) $p->net_pay],
            ['account' => $bank->gl_account_id, 'credit' => (float) $p->net_pay, 'money_account_id' => $bank->id],
        ]);
        $p->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => auth()->id(), 'money_account_id' => $bank->id,
            'payment_reference' => $reference, 'payment_journal_id' => $je->id]);
    }

    public function payStatutory(StatutoryReturn $r, int $moneyAccountId, string $date, ?string $reference): void
    {
        if ($r->status === 'paid') {
            throw new FinanceException('This return is already paid.');
        }
        $bank = MoneyAccount::findOrFail($moneyAccountId);
        $this->money->assertLinked($bank);
        if ($this->money->balance($bank) + Money::EPSILON < (float) $r->amount) {
            throw new FinanceException('Not enough money in '.$bank->name.'.');
        }
        $je = $this->ledger->post([
            'date' => $date, 'memo' => strtoupper($r->type).' payment for '.$r->period->name, 'source_type' => 'statutory_payment',
            'source_id' => $r->id, 'reference' => $reference,
        ], [
            ['account' => Accounts::id(StatutoryReturn::LIABILITY_KEYS[$r->type] ?? 'payroll_deductions'), 'debit' => (float) $r->amount],
            ['account' => $bank->gl_account_id, 'credit' => (float) $r->amount, 'money_account_id' => $bank->id],
        ]);
        $r->update(['status' => 'paid', 'paid_at' => $date, 'reference' => $reference, 'paid_by' => auth()->id(),
            'money_account_id' => $bank->id, 'journal_entry_id' => $je->id]);
    }

    /** Due day per return type comes from settings; defaults follow the prod StatutoryPayrollService. */
    public function dueDate(string $type, Carbon $month): Carbon
    {
        $next = $month->copy()->startOfMonth()->addMonthNoOverflow();
        $day = FinanceSettings::get('statutory_due_day_'.$type) ?? (in_array($type, ['paye', 'sdl'], true) ? '7' : 'last');

        return $day === 'last' ? $next->endOfMonth()->startOfDay() : $next->day(min((int) $day, $next->daysInMonth));
    }
}
