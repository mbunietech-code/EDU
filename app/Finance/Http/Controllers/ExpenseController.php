<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Department;
use App\Finance\Models\Expense;
use App\Finance\Models\ExpenseCategory;
use App\Finance\Models\RecurringExpense;
use App\Finance\Services\AttachmentService;
use App\Finance\Services\ExpenseService;
use App\Finance\Support\Audit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->input('tab', 'all');
        $monthTotal = (float) Expense::whereIn('status', ['approved', 'paid'])->whereBetween('spent_at', [today()->startOfMonth(), today()])->sum(DB::raw('amount + tax_amount'));
        $pendingClaims = Expense::where('payment_mode', 'claim')->whereIn('status', ['pending_approval', 'approved'])->count();
        $pending = Expense::where('status', 'pending_approval')->count();
        $byCategory = Expense::whereIn('status', ['approved', 'paid'])->whereBetween('spent_at', [today()->startOfYear(), today()])
            ->select('category', DB::raw('SUM(amount) as total'))->groupBy('category')->orderByDesc('total')->pluck('total', 'category')->all();
        $trend = [];
        for ($i = 5; $i >= 0; $i--) {
            $s = today()->startOfMonth()->subMonthsNoOverflow($i);
            $trend[$s->format('M y')] = (float) Expense::whereIn('status', ['approved', 'paid'])->whereBetween('spent_at', [$s, $s->copy()->endOfMonth()])->sum('amount');
        }

        $s = trim((string) $request->input('q'));
        $list = null;
        if (in_array($tab, ['all', 'claims', 'receipts'], true)) {
            $q = Expense::with(['expenseCategory', 'department', 'claimant', 'moneyAccount'])->latest('spent_at')->latest('id');
            if ($tab === 'claims') {
                $q->where('payment_mode', 'claim');
            }
            if ($tab === 'receipts') {
                $q->whereNotIn('status', ['legacy'])->whereNull('receipt_verified_at');
            }
            $q->when($s, fn ($w) => $w->where(fn ($x) => $x->where('label', 'like', "%$s%")->orWhere('number', 'like', "%$s%")->orWhere('reference', 'like', "%$s%")))
                ->when($request->input('status'), fn ($w, $st) => $w->where('status', $st))
                ->when($request->input('category'), fn ($w, $c) => $w->where('expense_category_id', $c))
                ->when($request->input('department'), fn ($w, $d) => $w->where('finance_department_id', $d))
                ->when($request->date('from'), fn ($w, $d) => $w->whereDate('spent_at', '>=', $d))
                ->when($request->date('to'), fn ($w, $d) => $w->whereDate('spent_at', '<=', $d));
            $list = $q->paginate(15)->withQueryString();
        }
        $categories = ExpenseCategory::with('account')->orderBy('name')->get();
        $departments = Department::orderBy('name')->get();
        $recurring = $tab === 'recurring' ? RecurringExpense::with(['category', 'moneyAccount', 'department'])->orderBy('next_due_on')->get() : collect();
        $deptSpend = $tab === 'centres' ? Expense::whereIn('status', ['approved', 'paid'])->whereBetween('spent_at', [today()->startOfYear(), today()])
            ->groupBy('finance_department_id')->select('finance_department_id', DB::raw('SUM(amount) as total'))->pluck('total', 'finance_department_id') : collect();

        return view('finance.expenses.index', compact('tab', 'monthTotal', 'pendingClaims', 'pending', 'byCategory', 'trend', 'list', 'categories',
            'departments', 'recurring', 'deptSpend') + [
                'moneyOptions' => $this->moneyOptions(), 'accounts' => $this->accountOptions(['expense']),
                'dueRecurring' => RecurringExpense::where('is_active', true)->whereDate('next_due_on', '<=', today())->count(),
            ]);
    }

    public function create()
    {
        return view('finance.expenses.form', ['expense' => new Expense(['spent_at' => today(), 'payment_mode' => 'paid'])] + $this->formOptions());
    }

    public function store(Request $request, ExpenseService $svc)
    {
        $e = $svc->save($this->data($request), $request->file('receipt'));
        if ($request->input('after') === 'submit') {
            $svc->submit($e);

            return $this->done("Expense {$e->number} sent for approval.", route('fin.expenses.show', $e));
        }

        return $this->done("Expense {$e->number} saved as draft.", route('fin.expenses.show', $e));
    }

    public function show(Expense $expense)
    {
        $expense->load(['expenseCategory', 'department', 'claimant', 'moneyAccount', 'journal.lines.account', 'verifier', 'creator', 'approver']);

        return view('finance.expenses.show', ['expense' => $expense, 'moneyOptions' => $this->moneyOptions()]);
    }

    public function edit(Expense $expense)
    {
        abort_unless(in_array($expense->status, ['draft', 'returned'], true), 403, 'Only draft or returned expenses can be edited.');

        return view('finance.expenses.form', ['expense' => $expense] + $this->formOptions());
    }

    public function update(Request $request, Expense $expense, ExpenseService $svc)
    {
        $svc->save($this->data($request), $request->file('receipt'), $expense);
        if ($request->input('after') === 'submit') {
            $svc->submit($expense->fresh());
        }

        return $this->done("Expense {$expense->number} updated.", route('fin.expenses.show', $expense));
    }

    public function submit(Expense $expense, ExpenseService $svc)
    {
        $svc->submit($expense);

        return $this->done("Expense {$expense->number} sent for approval.");
    }

    public function verify(Expense $expense, ExpenseService $svc)
    {
        $svc->verifyReceipt($expense);

        return $this->done('Receipt verified.');
    }

    public function reimburse(Request $request, Expense $expense, ExpenseService $svc)
    {
        $data = $request->validate([
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $svc->reimburse($expense, $data['money_account_id'], $data['paid_on'], $data['reference'] ?? null);

        return $this->done('Claim reimbursed and posted.');
    }

    public function storeCategory(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:finance_expense_categories,name'],
            'gl_account_id' => ['required', 'integer', 'exists:finance_gl_accounts,id'],
            'requires_receipt' => ['nullable', 'boolean'],
        ]);
        $c = ExpenseCategory::create($data + ['requires_receipt' => $request->boolean('requires_receipt')]);
        Audit::log('expense_category.created', $c, 'Expense category created: '.$c->name);

        return $this->done('Category added.');
    }

    public function updateCategory(Request $request, ExpenseCategory $category)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:finance_expense_categories,name,'.$category->id],
            'gl_account_id' => ['required', 'integer', 'exists:finance_gl_accounts,id'],
        ]);
        $category->update($data + ['requires_receipt' => $request->boolean('requires_receipt'), 'is_active' => $request->boolean('is_active')]);
        Audit::log('expense_category.updated', $category, 'Expense category updated: '.$category->name);

        return $this->done('Category updated.');
    }

    public function storeDepartment(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:20', 'unique:finance_departments,code'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $d = Department::create($data + ['status' => 'active']);
        Audit::log('department.created', $d, 'Cost centre created: '.$d->name);

        return $this->done('Cost centre added. It is shared with HR (finance_departments).');
    }

    public function storeRecurring(Request $request)
    {
        $data = $this->recurringData($request);
        $r = RecurringExpense::create($data + ['created_by' => auth()->id(), 'is_active' => true]);
        Audit::log('recurring_expense.created', $r, 'Recurring expense created: '.$r->label);

        return $this->done('Recurring expense saved. Use “Generate due” to create drafts when they fall due.');
    }

    public function updateRecurring(Request $request, RecurringExpense $recurring)
    {
        $recurring->update($this->recurringData($request) + ['is_active' => $request->boolean('is_active')]);
        Audit::log('recurring_expense.updated', $recurring, 'Recurring expense updated: '.$recurring->label);

        return $this->done('Recurring expense updated.');
    }

    public function generate(ExpenseService $svc)
    {
        $n = $svc->generateRecurring();

        return $this->done($n ? "{$n} draft expense(s) created from recurring templates. Attach receipts and send them for approval." : 'No recurring expenses are due.');
    }

    private function recurringData(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:200'],
            'expense_category_id' => ['required', 'integer', 'exists:finance_expense_categories,id'],
            'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'frequency' => ['required', 'in:weekly,monthly,quarterly,yearly'],
            'next_due_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:next_due_on'],
        ]);
    }

    private function formOptions(): array
    {
        return [
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(),
            'departments' => $this->departmentOptions(),
            'moneyOptions' => $this->moneyOptions(),
            'taxCodes' => $this->taxCodes()->where('kind', 'vat'),
            'staff' => User::where('is_admin', true)->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    private function data(Request $request): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:1'],
            'expense_category_id' => ['required', 'integer', 'exists:finance_expense_categories,id'],
            'payment_mode' => ['required', 'in:paid,claim'],
            'money_account_id' => ['nullable', 'integer', 'exists:finance_money_accounts,id', 'required_if:payment_mode,paid'],
            'claimant_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'tax_code_id' => ['nullable', 'integer', 'exists:finance_tax_codes,id'],
            'spent_at' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'receipt' => ['nullable', ...AttachmentService::RULE],
        ]);
    }
}
