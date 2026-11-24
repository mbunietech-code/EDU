<?php

namespace App\Hr\Services;

use App\Hr\Models\Approval;
use App\Hr\Models\OvertimeRequest;
use App\Hr\Models\PayrollItem;
use App\Hr\Models\PayrollPeriod;
use App\Hr\Models\Person;
use App\Hr\Models\SalaryChange;
use App\Hr\Support\Audit;
use App\Hr\Support\HrException;
use App\Hr\Support\HrSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Payroll preparation (module 11). HR drafts → HR Manager approves (not the
 * preparer) → submitted to Finance. Finance verifies and pays; HR never pays.
 * A submitted run is locked; if Finance returns it, HR revises a new version.
 *
 * HR statuses on finance_payroll_periods: draft, hr_pending, hr_approved,
 * then Finance's: submitted → reviewed → pending_approval → approved → paid
 * (or returned, which HR can revise).
 */
class PayrollService
{
    public const HR_EDITABLE = ['draft', 'returned'];

    public function __construct(private ApprovalService $approvals)
    {
    }

    public function createDraft(Carbon $month): PayrollPeriod
    {
        $month = $month->copy()->startOfMonth();
        $period = PayrollPeriod::whereDate('period_month', $month->toDateString())->first();
        if ($period && ! in_array($period->status, self::HR_EDITABLE, true)) {
            throw new HrException("Payroll for {$month->format('F Y')} is past HR preparation ({$period->status}).");
        }

        return DB::transaction(function () use ($month, $period) {
            $period ??= new PayrollPeriod(['period_month' => $month->toDateString(), 'created_by' => auth()->id()]);
            if ($period->exists && $period->status === 'returned') {
                $period->hr_version = (int) $period->hr_version + 1;
            }
            $period->fill(['name' => 'Payroll '.$month->format('F Y'), 'status' => 'draft', 'created_by' => auth()->id(), 'prepared_at' => now()])->save();
            $period->items()->delete();

            $people = Person::with(['department', 'position', 'payGroup'])->active()->where('basic_salary', '>', 0)
                ->where(fn ($q) => $q->whereNull('hire_date')->orWhereDate('hire_date', '<=', $month->copy()->endOfMonth()))->get();
            foreach ($people as $p) {
                PayrollItem::create($this->line($p, $period, $month));
            }
            $this->recalc($period);
            Audit::log('payroll.drafted', $period, "Payroll draft {$period->name} v{$period->hr_version} prepared for {$people->count()} people");

            return $period->fresh();
        });
    }

    private function line(Person $p, PayrollPeriod $period, Carbon $month): array
    {
        $statutory = $p->payGroup ? (bool) $p->payGroup->statutory : in_array($p->worker_type, ['employee', 'contractor'], true);
        $basic = (float) $p->basic_salary;
        $allow = (float) $p->allowances;
        $otHours = (float) OvertimeRequest::where('staff_id', $p->id)->where('status', 'approved')->whereNull('payroll_period_id')
            ->whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])->sum('hours');
        $ot = round($basic / max(1, HrSettings::float('monthly_hours')) * HrSettings::float('overtime_multiplier') * $otHours, 2);
        $gross = round($basic + $allow + $ot, 2);
        $nssf = $statutory ? round($gross * HrSettings::float('nssf_employee_rate'), 2) : 0;
        $taxable = $gross - $nssf;
        $paye = $statutory ? HrSettings::paye($taxable) : 0;
        $ded = round($nssf + $paye, 2);

        return [
            'finance_payroll_period_id' => $period->id, 'finance_staff_id' => $p->id, 'staff_number' => $p->staff_number, 'staff_name' => $p->fullName(),
            'department_name' => $p->department?->name, 'position_name' => $p->position?->name, 'basic_pay' => $basic, 'allowances' => $allow,
            'overtime_pay' => $ot, 'bonus_pay' => 0, 'gross_pay' => $gross, 'taxable_pay' => $taxable, 'tax_amount' => $paye, 'pension_amount' => $nssf,
            'insurance_amount' => 0, 'loan_deduction' => 0, 'other_deduction' => 0, 'total_deductions' => $ded, 'net_pay' => round($gross - $ded, 2),
            'nssf_employer' => $statutory ? round($gross * HrSettings::float('nssf_employer_rate'), 2) : 0,
            'sdl_amount' => $statutory ? round($gross * HrSettings::float('sdl_rate'), 2) : 0,
            'wcf_amount' => $statutory ? round($gross * HrSettings::float('wcf_rate'), 2) : 0,
            'payment_channel' => $p->bank_account_number ? 'bank' : ($p->mobile_money ? 'mobile_money' : null),
            'bank_name' => $p->bank_name, 'bank_account_number' => $p->bank_account_number, 'mobile_money' => $p->mobile_money,
        ];
    }

    /** Adjust one line (bonus, other deductions, loans) while still a draft. */
    public function adjust(PayrollItem $item, array $data): void
    {
        $period = $item->period;
        if (! in_array($period->status, self::HR_EDITABLE, true)) {
            throw new HrException('Submitted payroll cannot be changed. Ask Finance to return it first.');
        }
        $bonus = (float) ($data['bonus_pay'] ?? 0);
        $loan = (float) ($data['loan_deduction'] ?? 0);
        $other = (float) ($data['other_deduction'] ?? 0);
        $gross = round((float) $item->basic_pay + (float) $item->allowances + (float) $item->overtime_pay + $bonus, 2);
        $nssf = (float) $item->pension_amount > 0 || (float) $item->nssf_employer > 0 ? round($gross * HrSettings::float('nssf_employee_rate'), 2) : 0;
        $paye = (float) $item->tax_amount > 0 || $nssf > 0 ? HrSettings::paye($gross - $nssf) : 0;
        $ded = round($nssf + $paye + $loan + $other, 2);
        if ($ded > $gross) {
            throw new HrException('Deductions cannot be more than gross pay.');
        }
        $before = $item->only(['bonus_pay', 'loan_deduction', 'other_deduction', 'net_pay']);
        $item->update(['bonus_pay' => $bonus, 'loan_deduction' => $loan, 'other_deduction' => $other, 'gross_pay' => $gross, 'taxable_pay' => $gross - $nssf,
            'pension_amount' => $nssf, 'tax_amount' => $paye, 'total_deductions' => $ded, 'net_pay' => round($gross - $ded, 2)]);
        $this->recalc($period);
        Audit::log('payroll.adjusted', $period, "Payroll line adjusted for {$item->staff_name}", ['before' => $before]);
    }

    public function recalc(PayrollPeriod $p): void
    {
        $i = $p->items()->get();
        $s = fn ($k) => round($i->sum(fn ($r) => (float) $r->{$k}), 2);
        $p->update([
            'staff_count' => $i->count(), 'basic_pay' => $s('basic_pay'), 'total_allowances' => $s('allowances'), 'overtime_pay' => $s('overtime_pay'),
            'bonus_pay' => $s('bonus_pay'), 'gross_pay' => $s('gross_pay'), 'taxable_pay' => $s('taxable_pay'), 'tax_amount' => $s('tax_amount'),
            'pension_amount' => $s('pension_amount'), 'insurance_amount' => $s('insurance_amount'), 'loan_deductions' => $s('loan_deduction'),
            'other_deductions' => $s('other_deduction'), 'total_deductions' => $s('total_deductions'), 'net_pay' => $s('net_pay'),
            'nssf_employer' => $s('nssf_employer'), 'sdl_amount' => $s('sdl_amount'), 'wcf_amount' => $s('wcf_amount'),
            'employer_cost' => round($s('gross_pay') + $s('nssf_employer') + $s('sdl_amount') + $s('wcf_amount'), 2),
        ]);
    }

    /** @return list<string> */
    public function validate(PayrollPeriod $p): array
    {
        $issues = [];
        foreach ($p->items as $i) {
            if (! $i->bank_account_number && ! $i->mobile_money) {
                $issues[] = "{$i->staff_name}: no bank account or mobile money number.";
            }
            if ((float) $i->net_pay <= 0) {
                $issues[] = "{$i->staff_name}: net pay is zero or negative.";
            }
        }
        if (! $p->items->count()) {
            $issues[] = 'No people with a salary on this run.';
        }

        return $issues;
    }

    public function submitForApproval(PayrollPeriod $p): void
    {
        if (! in_array($p->status, self::HR_EDITABLE, true)) {
            throw new HrException('Only drafts can be sent for HR approval.');
        }
        if ($issues = $this->validate($p->fresh('items'))) {
            throw new HrException('Fix before approval: '.implode(' ', array_slice($issues, 0, 3)));
        }
        DB::transaction(function () use ($p) {
            $p->update(['status' => 'hr_pending']);
            $this->approvals->submit('payroll', $p, "Payroll {$p->name} v{$p->hr_version} · net ".hr_money($p->net_pay), null);
        });
    }

    public function decided(PayrollPeriod $p, bool $approved, Approval $a): void
    {
        if ($p->status !== 'hr_pending') {
            return;
        }
        $p->update($approved
            ? ['status' => 'hr_approved', 'hr_approved_by' => $a->decided_by, 'hr_approved_at' => now()]
            : ['status' => 'draft', 'return_reason' => $a->comment]);
    }

    /**
     * Hand the approved run to Finance. With FINANCE_API_KEY set, it is posted
     * to the Finance system's API; otherwise it is marked submitted locally
     * (after integration both share the table, so status "submitted" is the contract).
     */
    public function submitToFinance(PayrollPeriod $p): string
    {
        if ($p->status !== 'hr_approved') {
            throw new HrException('Only HR-approved payroll can be submitted to Finance.');
        }
        $p->load('items');
        $reference = 'HR-PAY-'.$p->period_month->format('Ym').'-v'.$p->hr_version;
        $sync = 'not_configured';
        $message = 'Finance API key not set: marked submitted in this database only.';
        if ($key = config('services.finance.key')) {
            try {
                $resp = Http::timeout(15)->acceptJson()->withHeaders(['X-Finance-Key' => $key])->post(rtrim(config('services.finance.url'), '/').'/payroll-runs', [
                    'period_month' => $p->period_month->format('Y-m'), 'hr_reference' => $reference, 'name' => $p->name,
                    'items' => $p->items->map(fn ($i) => collect($i->toArray())->except(['id', 'finance_payroll_period_id', 'created_at', 'updated_at'])->all())->values()->all(),
                ]);
                if ($resp->successful()) {
                    $sync = 'sent';
                    $message = 'Received by Finance (status '.($resp->json('status') ?? '?').').';
                } else {
                    throw new HrException('Finance rejected the payroll: '.($resp->json('message') ?? 'HTTP '.$resp->status()));
                }
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                throw new HrException('Could not reach the Finance system. Nothing was submitted; try again later.');
            }
        }
        $p->update(['status' => 'submitted', 'hr_reference' => $reference, 'hr_submitted_by' => auth()->id(), 'hr_submitted_at' => now(),
            'finance_sync_status' => $sync, 'finance_sync_message' => $message]);
        OvertimeRequest::where('status', 'approved')->whereNull('payroll_period_id')
            ->whereBetween('date', [$p->period_month->toDateString(), $p->period_month->copy()->endOfMonth()->toDateString()])->update(['payroll_period_id' => $p->id]);
        Audit::log('payroll.submitted', $p, "Payroll {$p->name} submitted to Finance ({$reference}). {$message}");

        return $message;
    }

    /** Asks Finance for the latest status of a submitted run (when the API is configured). */
    public function refreshFromFinance(PayrollPeriod $p): string
    {
        if (! ($key = config('services.finance.key'))) {
            return 'Finance API key not set.';
        }
        try {
            $resp = Http::timeout(10)->acceptJson()->withHeaders(['X-Finance-Key' => $key])->get(rtrim(config('services.finance.url'), '/').'/payroll-runs/'.$p->period_month->format('Y-m'));
        } catch (\Throwable) {
            return 'Finance system not reachable.';
        }
        if (! $resp->successful()) {
            return 'Finance answered HTTP '.$resp->status().'.';
        }
        $status = $resp->json('status');
        $p->update(['status' => $status, 'return_reason' => $resp->json('return_reason'), 'finance_sync_message' => 'Last checked '.now()->format('d M H:i').': '.$status]);

        return 'Finance status: '.$status;
    }

    public function requestSalaryChange(Person $p, array $data): SalaryChange
    {
        return DB::transaction(function () use ($p, $data) {
            $c = SalaryChange::create(['staff_id' => $p->id, 'old_basic' => $p->basic_salary, 'new_basic' => $data['new_basic'], 'old_allowances' => $p->allowances,
                'new_allowances' => $data['new_allowances'] ?? $p->allowances, 'effective_from' => $data['effective_from'], 'reason' => $data['reason'],
                'status' => 'pending', 'requested_by' => auth()->id()]);
            $this->approvals->submit('salary_change', $c, 'Salary change · '.$p->fullName(), $p->id);

            return $c;
        });
    }

    public function salaryChangeDecided(SalaryChange $c, bool $approved): void
    {
        if ($c->status !== 'pending') {
            return;
        }
        $c->update(['status' => $approved ? 'approved' : 'rejected']);
        if ($approved) {
            $c->staff->update(['basic_salary' => $c->new_basic, 'allowances' => $c->new_allowances]);
        }
    }
}
