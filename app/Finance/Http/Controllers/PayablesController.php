<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Bill;
use App\Finance\Models\BillPayment;
use App\Finance\Models\Supplier;
use App\Finance\Services\PayablesService;
use App\Finance\Services\ReportService;
use App\Finance\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayablesController extends Controller
{
    public function index(Request $request, ReportService $reports)
    {
        $tab = $request->input('tab', 'bills');
        $aging = $reports->apAging(today()->toDateString());
        $thisMonth = (float) Bill::whereNotIn('status', ['draft', 'void', 'rejected'])->whereBetween('bill_date', [today()->startOfMonth(), today()])->sum('total');
        $pending = Bill::where('status', 'pending_approval')->count();
        $overdue = Bill::whereIn('status', Bill::OPEN_STATUSES)->whereDate('due_date', '<', today())->count();

        $bills = $suppliers = $settlements = $due = null;
        if ($tab === 'bills') {
            $q = Bill::with('supplier')->latest('id');
            if ($s = trim((string) $request->input('q'))) {
                $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhere('supplier_invoice_number', 'like', "%$s%")->orWhereHas('supplier', fn ($x) => $x->where('name', 'like', "%$s%")));
            }
            match ($request->input('filter')) {
                'overdue' => $q->whereIn('status', Bill::OPEN_STATUSES)->whereDate('due_date', '<', today()),
                'open' => $q->whereIn('status', Bill::OPEN_STATUSES),
                'draft' => $q->whereIn('status', ['draft', 'returned']),
                'pending' => $q->where('status', 'pending_approval'),
                'paid' => $q->where('status', 'paid'),
                default => null,
            };
            if ($sup = $request->input('supplier')) {
                $q->where('supplier_id', $sup);
            }
            $bills = $q->paginate(15)->withQueryString();
        } elseif ($tab === 'suppliers') {
            $suppliers = Supplier::query()->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('tin', 'like', "%$s%")))
                ->withCount('bills')->orderBy('name')->paginate(15)->withQueryString();
        } elseif ($tab === 'due') {
            $due = Bill::with('supplier')->whereIn('status', Bill::OPEN_STATUSES)->orderBy('due_date')->get()
                ->groupBy(fn ($b) => $b->due_date->lt(today()) ? 'Overdue' : ($b->due_date->lte(today()->addDays(7)) ? 'Due within 7 days' : ($b->due_date->lte(today()->addDays(30)) ? 'Due within 30 days' : 'Later')));
        } elseif ($tab === 'settlements') {
            $settlements = BillPayment::with(['bill.supplier', 'batch', 'moneyAccount'])->latest('id')->paginate(20)->withQueryString();
        }

        return view('finance.payables.index', compact('tab', 'aging', 'thisMonth', 'pending', 'overdue', 'bills', 'suppliers', 'due', 'settlements')
            + ['supplierOptions' => Supplier::orderBy('name')->pluck('name', 'id')->all(), 'expenseAccounts' => $this->accountOptions(['expense'])]);
    }

    public function supplier(Supplier $supplier)
    {
        $supplier->load(['bankChanges.requester', 'defaultExpenseAccount']);
        $bills = $supplier->bills()->latest('bill_date')->get();
        $payments = BillPayment::with('bill')->whereIn('bill_id', $bills->pluck('id'))->where('status', 'paid')->latest('paid_on')->get();

        // Statement: bills (credit) and payments (debit) with running balance.
        $rows = collect();
        foreach ($bills->whereNotIn('status', ['draft', 'void', 'rejected', 'returned', 'pending_approval']) as $b) {
            $rows->push(['date' => $b->bill_date, 'doc' => $b->number, 'text' => 'Bill'.($b->supplier_invoice_number ? ' '.$b->supplier_invoice_number : ''), 'charge' => (float) $b->total, 'paid' => 0, 'url' => route('fin.payables.bills.show', $b)]);
        }
        foreach ($payments as $p) {
            $rows->push(['date' => $p->paid_on, 'doc' => $p->bill->number, 'text' => 'Payment'.($p->reference ? ' ref '.$p->reference : ''), 'charge' => 0, 'paid' => (float) $p->amount, 'url' => route('fin.payables.bills.show', $p->bill)]);
        }
        $running = 0;
        $statement = $rows->sortBy(fn ($r) => $r['date']->format('Ymd'))->values()->map(function ($r) use (&$running) {
            $running += $r['charge'] - $r['paid'];

            return $r + ['balance' => round($running, 2)];
        });

        return view('finance.payables.supplier', compact('supplier', 'bills', 'statement') + ['expenseAccounts' => $this->accountOptions(['expense'])]);
    }

    public function storeSupplier(Request $request, PayablesService $payables)
    {
        $supplier = $payables->saveSupplier($this->supplierData($request));

        return $this->done('Supplier saved.'.($request->filled('bank_account_number') || $request->filled('mobile_money') ? ' Payment details were sent for approval.' : ''), route('fin.payables.suppliers.show', $supplier));
    }

    public function updateSupplier(Request $request, Supplier $supplier, PayablesService $payables)
    {
        $payables->saveSupplier($this->supplierData($request, false), $supplier);

        return $this->done('Supplier updated.');
    }

    public function bankChange(Request $request, Supplier $supplier, PayablesService $payables)
    {
        $data = $request->validate([
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:60', 'required_without:mobile_money'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'mobile_money' => ['nullable', 'string', 'max:40'],
            'bank_change_reason' => ['required', 'string', 'max:500'],
        ]);
        $payables->requestBankChange($supplier, $data);

        return $this->done('Change of payment details sent for approval. Current details stay in use until approved.');
    }

    public function createBill(Request $request)
    {
        return view('finance.payables.bill-form', $this->billFormData(new Bill([
            'bill_date' => today(), 'due_date' => today()->addDays(30), 'supplier_id' => $request->input('supplier'),
        ])));
    }

    public function storeBill(Request $request, PayablesService $payables)
    {
        [$data, $lines] = $this->billData($request);
        $bill = $payables->saveBill($data, $lines);
        if ($request->input('after') === 'submit') {
            $payables->submitBill($bill);

            return $this->done("Bill {$bill->number} saved and sent for approval.", route('fin.payables.bills.show', $bill));
        }

        return $this->done("Bill {$bill->number} saved as draft.", route('fin.payables.bills.show', $bill));
    }

    public function bill(Bill $bill)
    {
        $bill->load(['supplier', 'lines.account', 'lines.taxCode', 'lines.withholdingCode', 'payments.batch', 'payments.moneyAccount', 'journal.lines.account', 'purchaseOrder', 'department', 'creator', 'approver']);

        return view('finance.payables.bill', compact('bill'));
    }

    public function editBill(Bill $bill)
    {
        abort_unless(in_array($bill->status, ['draft', 'returned'], true), 403, 'Only draft or returned bills can be edited.');

        return view('finance.payables.bill-form', $this->billFormData($bill->load('lines')));
    }

    public function updateBill(Request $request, Bill $bill, PayablesService $payables)
    {
        [$data, $lines] = $this->billData($request);
        $payables->saveBill($data, $lines, $bill);
        if ($request->input('after') === 'submit') {
            $payables->submitBill($bill->fresh());

            return $this->done("Bill {$bill->number} updated and sent for approval.", route('fin.payables.bills.show', $bill));
        }

        return $this->done("Bill {$bill->number} updated.", route('fin.payables.bills.show', $bill));
    }

    public function submitBill(Bill $bill, PayablesService $payables)
    {
        $payables->submitBill($bill);

        return $this->done("Bill {$bill->number} sent for approval.");
    }

    public function voidBill(Request $request, Bill $bill, PayablesService $payables)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $payables->voidBill($bill, $data['reason']);

        return $this->done("Bill {$bill->number} voided.");
    }

    private function supplierData(Request $request, bool $withBank = true): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'tin' => ['nullable', 'string', 'max:40'],
            'vrn' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'default_expense_account_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'status' => ['nullable', 'in:active,inactive'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ] + ($withBank ? [
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'max:60'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'mobile_money' => ['nullable', 'string', 'max:40'],
        ] : [])) + ['status' => $request->input('status', 'active')];
    }

    private function billData(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:finance_suppliers,id'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:80'],
            'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'bill_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:bill_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.gl_account_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'lines.*.tax_code_id' => ['nullable', 'integer', 'exists:finance_tax_codes,id'],
            'lines.*.withholding_code_id' => ['nullable', 'integer', 'exists:finance_tax_codes,id'],
        ]);
        $lines = $data['lines'];
        unset($data['lines']);

        return [$data, $lines];
    }

    private function billFormData(Bill $bill): array
    {
        return [
            'bill' => $bill,
            'supplierOptions' => Supplier::where('status', 'active')->orderBy('name')->pluck('name', 'id')->all(),
            'accounts' => $this->accountOptions(['expense', 'asset']),
            'taxCodes' => $this->taxCodes(),
            'departments' => $this->departmentOptions(),
        ];
    }
}
