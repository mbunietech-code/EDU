<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Bill;
use App\Finance\Models\GoodsReceipt;
use App\Finance\Models\PaymentBatch;
use App\Finance\Models\PurchaseOrder;
use App\Finance\Models\PurchaseRequest;
use App\Finance\Models\Supplier;
use App\Finance\Services\MoneyService;
use App\Finance\Services\PayablesService;
use App\Finance\Services\PurchaseService;
use Illuminate\Http\Request;

class PurchasesController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->input('tab', 'pipeline');
        $stages = [
            'Requests awaiting approval' => [PurchaseRequest::where('status', 'pending_approval')->count(), route('fin.purchases.index', ['tab' => 'requests', 'status' => 'pending_approval'])],
            'Approved requests to order' => [PurchaseRequest::where('status', 'approved')->count(), route('fin.purchases.index', ['tab' => 'requests', 'status' => 'approved'])],
            'Orders awaiting approval' => [PurchaseOrder::where('status', 'pending_approval')->count(), route('fin.purchases.index', ['tab' => 'orders', 'status' => 'pending_approval'])],
            'Orders to receive' => [PurchaseOrder::whereIn('status', ['approved', 'partially_received'])->count(), route('fin.purchases.index', ['tab' => 'orders', 'status' => 'approved'])],
            'Received, to bill' => [PurchaseOrder::whereIn('status', ['received', 'partially_received'])->count(), route('fin.purchases.index', ['tab' => 'orders', 'status' => 'received'])],
            'Batches to release' => [PaymentBatch::where('status', 'approved')->count(), route('fin.purchases.index', ['tab' => 'batches', 'status' => 'approved'])],
        ];
        $openCommitments = (float) PurchaseOrder::whereIn('status', ['approved', 'partially_received'])->sum('total');
        $thisMonth = (float) PaymentBatch::where('status', 'released')->whereBetween('payment_date', [today()->startOfMonth(), today()])->sum('total');
        $pending = PurchaseRequest::where('status', 'pending_approval')->count() + PurchaseOrder::where('status', 'pending_approval')->count() + PaymentBatch::where('status', 'pending_approval')->count();

        $status = $request->input('status');
        $search = trim((string) $request->input('q'));
        $list = match ($tab) {
            'requests' => PurchaseRequest::with(['department', 'requester'])->when($status, fn ($q) => $q->where('status', $status))
                ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', "%$search%")->orWhere('title', 'like', "%$search%")))->latest('id')->paginate(15)->withQueryString(),
            'orders' => PurchaseOrder::with('supplier')->when($status === 'received', fn ($q) => $q->whereIn('status', ['received', 'partially_received']), fn ($q) => $q->when($status, fn ($w) => $status === 'approved' ? $w->whereIn('status', ['approved', 'partially_received']) : $w->where('status', $status)))
                ->when($search, fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', "%$search%")->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%$search%"))))->latest('id')->paginate(15)->withQueryString(),
            'receipts' => GoodsReceipt::with(['order.supplier', 'receiver'])->latest('id')->paginate(15)->withQueryString(),
            'invoices' => Bill::with('supplier')->whereNotNull('purchase_order_id')->latest('id')->paginate(15)->withQueryString(),
            'batches' => PaymentBatch::with(['moneyAccount', 'creator'])->withCount('payments')->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(15)->withQueryString(),
            default => null,
        };
        $recent = $tab === 'pipeline' ? PurchaseOrder::with('supplier')->latest('id')->take(8)->get() : null;

        return view('finance.purchases.index', compact('tab', 'stages', 'openCommitments', 'thisMonth', 'pending', 'list', 'recent', 'status'));
    }

    // ---------- Purchase requests ----------

    public function createRequest()
    {
        return view('finance.purchases.request-form', ['pr' => new PurchaseRequest(['needed_by' => today()->addDays(14)])] + $this->prOptions());
    }

    public function storeRequest(Request $request, PurchaseService $svc)
    {
        [$data, $items] = $this->prData($request);
        $pr = $svc->saveRequest($data, $items);
        if ($request->input('after') === 'submit') {
            $svc->submitRequest($pr);
        }

        return $this->done("Purchase request {$pr->number} ".($request->input('after') === 'submit' ? 'sent for approval.' : 'saved.'), route('fin.purchases.requests.show', $pr));
    }

    public function showRequest(PurchaseRequest $pr)
    {
        return view('finance.purchases.request', ['pr' => $pr->load(['items', 'department', 'supplier', 'requester', 'order'])]);
    }

    public function editRequest(PurchaseRequest $pr)
    {
        abort_unless(in_array($pr->status, ['draft', 'returned'], true), 403, 'Only draft or returned requests can be edited.');

        return view('finance.purchases.request-form', ['pr' => $pr->load('items')] + $this->prOptions());
    }

    public function updateRequest(Request $request, PurchaseRequest $pr, PurchaseService $svc)
    {
        [$data, $items] = $this->prData($request);
        $svc->saveRequest($data, $items, $pr);
        if ($request->input('after') === 'submit') {
            $svc->submitRequest($pr->fresh());
        }

        return $this->done("Purchase request {$pr->number} updated.", route('fin.purchases.requests.show', $pr));
    }

    public function submitRequest(PurchaseRequest $pr, PurchaseService $svc)
    {
        $svc->submitRequest($pr);

        return $this->done("Purchase request {$pr->number} sent for approval.");
    }

    // ---------- Purchase orders ----------

    public function createOrder(Request $request)
    {
        $po = new PurchaseOrder(['order_date' => today(), 'expected_date' => today()->addDays(7)]);
        $lines = [];
        if ($prId = $request->input('request')) {
            $pr = PurchaseRequest::with('items')->findOrFail($prId);
            abort_unless($pr->status === 'approved', 403, 'Only approved purchase requests can be ordered.');
            $po->purchase_request_id = $pr->id;
            $po->supplier_id = $pr->supplier_id;
            $lines = $pr->items->map(fn ($i) => ['description' => $i->description, 'quantity' => $i->quantity, 'unit_cost' => $i->unit_cost])->all();
        }

        return view('finance.purchases.order-form', ['po' => $po, 'lines' => $lines] + $this->poOptions());
    }

    public function storeOrder(Request $request, PurchaseService $svc)
    {
        [$data, $lines] = $this->poData($request);
        $po = $svc->saveOrder($data, $lines);
        if ($request->input('after') === 'submit') {
            $svc->submitOrder($po);
        }

        return $this->done("Purchase order {$po->number} ".($request->input('after') === 'submit' ? 'sent for approval.' : 'saved.'), route('fin.purchases.orders.show', $po));
    }

    public function showOrder(PurchaseOrder $po)
    {
        return view('finance.purchases.order', ['po' => $po->load(['lines.account', 'lines.taxCode', 'supplier', 'request', 'receipts.receiver', 'bills', 'creator'])]);
    }

    public function editOrder(PurchaseOrder $po)
    {
        abort_unless(in_array($po->status, ['draft', 'returned'], true), 403, 'Only draft or returned orders can be edited.');

        return view('finance.purchases.order-form', ['po' => $po, 'lines' => $po->lines->toArray()] + $this->poOptions());
    }

    public function updateOrder(Request $request, PurchaseOrder $po, PurchaseService $svc)
    {
        [$data, $lines] = $this->poData($request);
        $svc->saveOrder($data, $lines, $po);
        if ($request->input('after') === 'submit') {
            $svc->submitOrder($po->fresh());
        }

        return $this->done("Purchase order {$po->number} updated.", route('fin.purchases.orders.show', $po));
    }

    public function submitOrder(PurchaseOrder $po, PurchaseService $svc)
    {
        $svc->submitOrder($po);

        return $this->done("Purchase order {$po->number} sent for approval.");
    }

    public function receive(Request $request, PurchaseOrder $po, PurchaseService $svc)
    {
        $data = $request->validate([
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'numeric', 'min:0'],
        ]);
        $grn = $svc->receive($po, $data['qty'], $data['received_on'], $data['notes'] ?? null);

        return $this->done("Receipt {$grn->number} recorded.");
    }

    public function bill(PurchaseOrder $po, PurchaseService $svc)
    {
        $bill = $svc->billFromOrder($po);

        return $this->done("Draft bill {$bill->number} created from {$po->number}. Check it against the supplier invoice, then send for approval.", route('fin.payables.bills.edit', $bill));
    }

    // ---------- Payment batches ----------

    public function createBatch(Request $request)
    {
        $bills = Bill::with('supplier')->whereIn('status', Bill::OPEN_STATUSES)->orderBy('due_date')->get()
            ->map(fn ($b) => ['bill' => $b, 'free' => round($b->balance() - $b->scheduledAmount(), 2)])->filter(fn ($r) => $r['free'] > 0)->values();

        return view('finance.purchases.batch-form', ['bills' => $bills, 'preselect' => (int) $request->input('bill'), 'moneyOptions' => $this->moneyOptions()]);
    }

    public function storeBatch(Request $request, PayablesService $payables)
    {
        $data = $request->validate([
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'payment_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'pay' => ['required', 'array'],
            'pay.*' => ['nullable', 'numeric', 'min:0'],
            'include' => ['required', 'array', 'min:1'],
        ], ['include.required' => 'Tick at least one bill to pay.']);
        $amounts = array_intersect_key($data['pay'], array_flip($data['include']));
        $batch = $payables->createBatch($data['money_account_id'], $data['payment_date'], $amounts, $data['notes'] ?? null);

        return $this->done("Payment batch {$batch->number} sent for approval.", route('fin.purchases.batches.show', $batch));
    }

    public function showBatch(PaymentBatch $batch, MoneyService $money)
    {
        $batch->load(['payments.bill.supplier', 'moneyAccount', 'creator', 'approver', 'releaser']);

        return view('finance.purchases.batch', ['batch' => $batch, 'balance' => $money->balance($batch->moneyAccount)]);
    }

    public function release(Request $request, PaymentBatch $batch, PayablesService $payables)
    {
        $data = $request->validate(['reference' => ['nullable', 'string', 'max:120']]);
        $payables->releaseBatch($batch, $data['reference'] ?? null);

        return $this->done("Batch {$batch->number} released and posted. Make the actual transfer in the bank or mobile money app if not done yet.");
    }

    private function prOptions(): array
    {
        return ['departments' => $this->departmentOptions(), 'supplierOptions' => Supplier::where('status', 'active')->orderBy('name')->pluck('name', 'id')->all()];
    }

    private function poOptions(): array
    {
        return [
            'supplierOptions' => Supplier::where('status', 'active')->orderBy('name')->pluck('name', 'id')->all(),
            'accounts' => $this->accountOptions(['expense', 'asset']),
            'taxCodes' => $this->taxCodes(),
            'requests' => PurchaseRequest::where('status', 'approved')->pluck('title', 'id')->all(),
        ];
    }

    private function prData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:finance_suppliers,id'],
            'needed_by' => ['nullable', 'date'],
            'justification' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0.01'],
            'items.*.unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);
        $items = $data['items'];
        unset($data['items']);

        return [$data, $items];
    }

    private function poData(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:finance_suppliers,id'],
            'purchase_request_id' => ['nullable', 'integer', 'exists:finance_purchase_requests,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.gl_account_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
            'lines.*.tax_code_id' => ['nullable', 'integer', 'exists:finance_tax_codes,id'],
        ]);
        $lines = $data['lines'];
        unset($data['lines']);

        return [$data, $lines];
    }
}
