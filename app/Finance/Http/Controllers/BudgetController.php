<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Budget;
use App\Finance\Models\BudgetRequest;
use App\Finance\Models\BudgetRevision;
use App\Finance\Services\BudgetService;
use App\Finance\Support\FinanceSettings;
use Illuminate\Http\Request;

class BudgetController extends Controller
{
    public function index(Request $request, BudgetService $budgets)
    {
        $tab = $request->input('tab', 'variance');
        $year = (int) $request->input('year', FinanceSettings::fiscalYearOf(today()));
        $department = $request->integer('department') ?: null;
        $variance = $budgets->variance($year, $department);
        $burn = $budgets->burnRate();
        $forecast = in_array($tab, ['variance', 'forecast'], true) ? $budgets->cashForecast(6) : null;
        $list = match ($tab) {
            'budgets' => Budget::with(['department', 'creator'])->orderByDesc('fiscal_year')->latest('id')->paginate(15)->withQueryString(),
            'revisions' => BudgetRevision::with(['budget', 'account', 'requester'])->latest('id')->paginate(15)->withQueryString(),
            'requests' => BudgetRequest::with(['department', 'account'])->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(15)->withQueryString(),
            default => null,
        };
        $pending = Budget::where('status', 'pending_approval')->count() + BudgetRevision::where('status', 'pending_approval')->count() + BudgetRequest::where('status', 'pending_approval')->count();
        $years = range(FinanceSettings::fiscalYearOf(today()) - 2, FinanceSettings::fiscalYearOf(today()) + 1);

        return view('finance.budgets.index', compact('tab', 'year', 'department', 'variance', 'burn', 'forecast', 'list', 'pending', 'years') + [
            'departments' => $this->departmentOptions(), 'accounts' => $this->accountOptions(['expense']),
        ]);
    }

    public function create(Request $request)
    {
        return view('finance.budgets.form', ['budget' => new Budget(['fiscal_year' => FinanceSettings::fiscalYearOf(today()), 'name' => 'Operating budget']), 'lines' => []] + $this->formOptions());
    }

    public function store(Request $request, BudgetService $svc)
    {
        [$data, $lines] = $this->data($request);
        $b = $svc->save($data, $lines);
        if ($request->input('after') === 'submit') {
            $svc->submit($b);
        }

        return $this->done("Budget saved".($request->input('after') === 'submit' ? ' and sent for approval.' : ' as draft.'), route('fin.budgets.show', $b));
    }

    public function show(Budget $budget, BudgetService $svc)
    {
        $budget->load(['lines.account', 'revisions.account', 'revisions.requester', 'department', 'creator']);
        $variance = $budget->status === 'approved' || $budget->status === 'superseded' ? $svc->variance($budget->fiscal_year, $budget->finance_department_id, $budget->id) : null;
        $months = $this->monthLabels();

        return view('finance.budgets.show', compact('budget', 'variance', 'months') + ['accounts' => $this->accountOptions(['expense', 'revenue'])]);
    }

    public function edit(Budget $budget)
    {
        abort_unless(in_array($budget->status, ['draft', 'returned'], true), 403, 'Approved budgets change through revisions.');
        $lines = $budget->lines->map(fn ($l) => ['gl_account_id' => $l->gl_account_id, 'months' => $l->months])->all();

        return view('finance.budgets.form', ['budget' => $budget, 'lines' => $lines] + $this->formOptions());
    }

    public function update(Request $request, Budget $budget, BudgetService $svc)
    {
        [$data, $lines] = $this->data($request);
        $svc->save($data, $lines, $budget);
        if ($request->input('after') === 'submit') {
            $svc->submit($budget->fresh());
        }

        return $this->done('Budget updated.', route('fin.budgets.show', $budget));
    }

    public function submit(Budget $budget, BudgetService $svc)
    {
        $svc->submit($budget);

        return $this->done('Budget sent for approval.');
    }

    public function revision(Request $request, Budget $budget, BudgetService $svc)
    {
        $data = $request->validate([
            'gl_account_id' => ['required', 'integer', 'exists:finance_gl_accounts,id'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'change_amount' => ['required', 'numeric', 'not_in:0'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $svc->requestRevision($budget, $data);

        return $this->done('Revision request sent for approval.');
    }

    /** Manual entry of a request received outside the API (e.g. by email from Digital Marketing). */
    public function storeRequest(Request $request, BudgetService $svc)
    {
        $data = $request->validate([
            'source_system' => ['required', 'in:digital_marketing,hr,other'],
            'source_reference' => ['nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:1'],
            'needed_by' => ['nullable', 'date'],
            'purpose' => ['nullable', 'string', 'max:2000'],
            'requested_by_name' => ['nullable', 'string', 'max:150'],
            'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'gl_account_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
        ]);
        $req = $svc->receiveRequest($data);

        return $this->done("Budget request {$req->number} recorded and sent for approval.", route('fin.budgets.index', ['tab' => 'requests']));
    }

    private function formOptions(): array
    {
        return ['departments' => $this->departmentOptions(), 'accounts' => $this->accountOptions(['expense', 'revenue']), 'months' => $this->monthLabels()];
    }

    /** @return list<string> fiscal month labels */
    private function monthLabels(): array
    {
        $start = FinanceSettings::fiscalStartMonth();

        return array_map(fn ($i) => date('M', mktime(0, 0, 0, (($start - 1 + $i) % 12) + 1, 1)), range(0, 11));
    }

    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'fiscal_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:80'],
            'lines.*.gl_account_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'lines.*.annual' => ['nullable', 'numeric', 'min:0'],
            'lines.*.months' => ['nullable', 'array', 'size:12'],
            'lines.*.months.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $lines = $data['lines'];
        unset($data['lines']);

        return [$data, $lines];
    }
}
