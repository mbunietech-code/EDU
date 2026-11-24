<?php

namespace App\Hr\Http\Controllers;

use App\Hr\Models\BenefitEnrollment;
use App\Hr\Models\BenefitPlan;
use App\Hr\Models\PayGroup;
use App\Hr\Models\PayrollItem;
use App\Hr\Models\PayrollPeriod;
use App\Hr\Models\Person;
use App\Hr\Models\SalaryChange;
use App\Hr\Services\GrowthService;
use App\Hr\Services\PayrollService;
use App\Hr\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PayController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        if (! $u->hrCan('hr.payroll.prepare') && ! $u->hrCan('hr.payroll.approve')) {
            // Self-service: own payslips only.
            $p = $this->me();

            return view('hr.payroll.mine', ['items' => PayrollItem::with('period')->where('finance_staff_id', $p->id)->whereHas('period', fn ($q) => $q->whereNotIn('status', ['draft', 'hr_pending', 'hr_approved']))->latest('id')->get()]);
        }
        $tab = $request->input('tab', 'drafts');
        $periods = PayrollPeriod::withCount('items')->orderByDesc('period_month')->get();
        $current = $periods->first();
        $groups = PayGroup::withCount('members')->get();
        $salaries = $tab === 'salaries' && $u->hrCan('hr.salary.view') ? Person::with(['department', 'payGroup'])->active()->orderBy('first_name')->get() : collect();
        $changes = $tab === 'adjustments' ? SalaryChange::with(['staff', 'requester'])->latest('id')->get() : collect();

        return view('hr.payroll.index', compact('tab', 'periods', 'current', 'groups', 'salaries', 'changes') + ['canSalary' => $u->hrCan('hr.salary.view')]);
    }

    public function draft(Request $request, PayrollService $svc)
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $p = $svc->createDraft(Carbon::createFromFormat('Y-m', $data['month']));

        return $this->done("Draft {$p->name} v{$p->hr_version} prepared for {$p->staff_count} people.", route('hr.payroll.show', $p));
    }

    public function show(Request $request, PayrollPeriod $period, PayrollService $svc)
    {
        $period->load('items');
        $canSalary = $request->user()->hrCan('hr.salary.view');
        if ($canSalary) {
            Audit::log('payroll.viewed', $period, "Payroll {$period->name} detail viewed");
        }
        $approval = \App\Hr\Models\Approval::where('approvable_type', 'payroll')->where('approvable_id', $period->id)->latest('id')->get();

        return view('hr.payroll.show', ['period' => $period, 'issues' => $svc->validate($period), 'canSalary' => $canSalary, 'approvals' => $approval,
            'editable' => in_array($period->status, PayrollService::HR_EDITABLE, true)]);
    }

    public function adjust(Request $request, PayrollItem $item, PayrollService $svc)
    {
        abort_unless($request->user()->hrCan('hr.salary.view'), 403, 'Adjusting pay lines needs salary access.');
        $svc->adjust($item, $request->validate(['bonus_pay' => ['nullable', 'numeric', 'min:0'], 'loan_deduction' => ['nullable', 'numeric', 'min:0'], 'other_deduction' => ['nullable', 'numeric', 'min:0']]));

        return $this->done('Line updated.');
    }

    public function submit(PayrollPeriod $period, PayrollService $svc)
    {
        $svc->submitForApproval($period);

        return $this->done('Draft sent to an HR approver. It cannot be the person who prepared it.');
    }

    public function toFinance(PayrollPeriod $period, PayrollService $svc)
    {
        return $this->done($svc->submitToFinance($period));
    }

    public function refresh(PayrollPeriod $period, PayrollService $svc)
    {
        return $this->done($svc->refreshFromFinance($period));
    }

    public function export(PayrollPeriod $period)
    {
        abort_unless(auth()->user()->hrCan('hr.salary.view'), 403);
        $rows = [['Person ID', 'Name', 'Department', 'Basic', 'Allowances', 'Overtime', 'Bonus', 'Gross', 'PAYE', 'NSSF', 'Other', 'Net']];
        foreach ($period->items as $i) {
            $rows[] = [$i->staff_number, $i->staff_name, $i->department_name, $i->basic_pay, $i->allowances, $i->overtime_pay, $i->bonus_pay, $i->gross_pay, $i->tax_amount, $i->pension_amount, (float) $i->loan_deduction + (float) $i->other_deduction, $i->net_pay];
        }
        Audit::log('payroll.exported', $period, "Payroll {$period->name} exported");

        return $this->csv(str_replace(' ', '-', strtolower($period->name)).'.csv', $rows);
    }

    public function payslip(Request $request, PayrollItem $item)
    {
        $u = $request->user();
        $own = (int) $u->person?->id === (int) $item->finance_staff_id;
        abort_unless($own || $u->hrCan('hr.salary.view'), 403, 'Payslips are private.');
        if (! $own) {
            Audit::log('payroll.payslip_viewed', $item->period, "Payslip viewed: {$item->staff_name}");
        }

        return view('hr.payroll.payslip', ['item' => $item->load('period')]);
    }

    public function storeGroup(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'worker_types' => ['nullable', 'array'], 'frequency' => ['required', 'in:monthly,weekly,per_session'],
            'pay_basis' => ['required', 'in:salary,hourly,stipend,fee'], 'notes' => ['nullable', 'string', 'max:500']]);
        $g = PayGroup::create($data + ['statutory' => $request->boolean('statutory')]);
        Audit::log('payroll.group', $g, 'Pay group saved: '.$g->name);

        return $this->done('Pay group saved.');
    }

    public function benefits(Request $request)
    {
        $tab = $request->input('tab', 'plans');
        $plans = BenefitPlan::withCount(['enrollments' => fn ($q) => $q->where('status', 'active')])->orderBy('name')->get();
        $me = $request->user()->person;
        $enrollments = BenefitEnrollment::with(['plan', 'staff'])->when(! $request->user()->hrCan('hr.benefits'), fn ($q) => $q->where('staff_id', $me?->id ?? 0))->latest('id')->get();

        return view('hr.benefits.index', compact('tab', 'plans', 'enrollments', 'me') + ['peopleOptions' => $request->user()->hrCan('hr.benefits') ? $this->peopleOptions() : []]);
    }

    public function storePlan(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'category' => ['required', 'in:health,pension,leave,training,transport,meals,other'], 'provider' => ['nullable', 'string', 'max:120'],
            'employer_contribution' => ['nullable', 'numeric', 'min:0'], 'employee_contribution' => ['nullable', 'numeric', 'min:0'], 'worker_types' => ['nullable', 'array'],
            'worker_types.*' => [Rule::in(array_keys(config('hr.worker_types')))], 'notes' => ['nullable', 'string', 'max:500']]);
        $p = BenefitPlan::create($data + ['worker_types' => $data['worker_types'] ?? null]);
        Audit::log('benefit.plan', $p, 'Benefit plan saved: '.$p->name);

        return $this->done('Benefit plan saved.');
    }

    public function enroll(Request $request, BenefitPlan $plan, GrowthService $svc)
    {
        $data = $request->validate(['staff_id' => ['required', 'integer', 'exists:finance_staff,id'], 'starts_on' => ['required', 'date']]);
        $svc->enroll($plan, Person::findOrFail($data['staff_id']), $data['starts_on']);

        return $this->done('Enrolled.');
    }

    public function endEnrollment(BenefitEnrollment $enrollment)
    {
        $enrollment->update(['status' => 'ended', 'ends_on' => today()]);
        Audit::log('benefit.ended', $enrollment, 'Benefit enrolment ended');

        return $this->done('Enrolment ended.');
    }
}
