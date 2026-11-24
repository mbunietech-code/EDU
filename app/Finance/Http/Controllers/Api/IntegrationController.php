<?php

namespace App\Finance\Http\Controllers\Api;

use App\Finance\Models\Bill;
use App\Finance\Models\BudgetRequest;
use App\Finance\Models\IntegrationKey;
use App\Finance\Models\PayrollPeriod;
use App\Finance\Models\Supplier;
use App\Finance\Services\BudgetService;
use App\Finance\Services\PayablesService;
use App\Finance\Services\PayrollService;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Inbound API for other MbunieHub systems (see docs/INTEGRATION.md).
 * Auth: header X-Finance-Key. Each key has scopes. Nothing here can
 * approve or pay: submissions always land in the Finance approval queue.
 */
class IntegrationController
{
    public function ping(Request $request): JsonResponse
    {
        $key = $this->key($request);

        return response()->json(['ok' => true, 'system' => $key->system, 'scopes' => $key->scopes]);
    }

    public function payrollRun(Request $request, PayrollService $payroll): JsonResponse
    {
        $key = $this->key($request, 'payroll.submit');
        $data = $request->validate([
            'period_month' => ['required', 'date_format:Y-m'],
            'hr_reference' => ['required', 'string', 'max:80'],
            'name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:2000'],
            'items.*.staff_name' => ['required', 'string', 'max:255'],
            'items.*.staff_number' => ['nullable', 'string', 'max:40'],
            'items.*.finance_staff_id' => ['nullable', 'integer'],
            'items.*.gross_pay' => ['required', 'numeric', 'min:0'],
            'items.*.net_pay' => ['required', 'numeric'],
            'items.*.total_deductions' => ['required', 'numeric', 'min:0'],
        ]);
        $period = $payroll->receiveFromHr([
            'period_month' => $data['period_month'].'-01', 'hr_reference' => $data['hr_reference'],
            'name' => $data['name'] ?? null, 'notes' => $data['notes'] ?? null, 'items' => $request->input('items'),
        ]);
        Audit::log('api.payroll_received', $period, 'Payroll received from HR via API key '.$key->key_prefix.'…');

        return response()->json(['id' => $period->id, 'status' => $period->status, 'net_pay' => (float) $period->net_pay, 'staff_count' => $period->staff_count], 201);
    }

    public function payrollStatus(Request $request, string $month): JsonResponse
    {
        $this->key($request, 'payroll.read');
        $p = PayrollPeriod::whereDate('period_month', Carbon::createFromFormat('Y-m', $month)->startOfMonth()->toDateString())->first();
        abort_unless($p, 404, 'No payroll for that month.');

        return response()->json(['id' => $p->id, 'status' => $p->status, 'status_label' => $p->statusLabel(), 'return_reason' => $p->return_reason,
            'approved_at' => $p->approved_at, 'paid_at' => $p->paid_at]);
    }

    public function budgetRequest(Request $request, BudgetService $budgets): JsonResponse
    {
        $key = $this->key($request, 'budget.request');
        $data = $request->validate([
            'source_reference' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:1'],
            'needed_by' => ['nullable', 'date'],
            'purpose' => ['nullable', 'string', 'max:2000'],
            'requested_by_name' => ['nullable', 'string', 'max:150'],
            'finance_department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
        ]);
        $req = $budgets->receiveRequest($data + ['source_system' => $key->system]);
        Audit::log('api.budget_request', $req, 'Budget request received via API key '.$key->key_prefix.'…');

        return response()->json(['number' => $req->number, 'status' => $req->status], 201);
    }

    public function budgetRequestStatus(Request $request, string $reference): JsonResponse
    {
        $key = $this->key($request, 'budget.read');
        $r = BudgetRequest::where('source_system', $key->system)->where('source_reference', $reference)->first();
        abort_unless($r, 404, 'Unknown request.');

        return response()->json(['number' => $r->number, 'status' => $r->status, 'decision_note' => $r->decision_note, 'decided_at' => $r->decided_at]);
    }

    /** Vendor bills from Digital Marketing (ad agencies, printers ...) land as draft bills for Finance to check. */
    public function vendorBill(Request $request, PayablesService $payables): JsonResponse
    {
        $key = $this->key($request, 'bill.submit');
        $data = $request->validate([
            'source_reference' => ['required', 'string', 'max:80'],
            'supplier_name' => ['required', 'string', 'max:150'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:80'],
            'bill_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:bill_date'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);
        if ($existing = Bill::where('source_system', $key->system)->where('source_reference', $data['source_reference'])->first()) {
            return response()->json(['number' => $existing->number, 'status' => $existing->status, 'duplicate' => true]);
        }
        $supplier = Supplier::firstOrCreate(['name' => $data['supplier_name']], ['code' => 'SUP-'.strtoupper(substr(md5($data['supplier_name']), 0, 6)), 'payment_terms_days' => 30, 'status' => 'active']);
        $lines = array_map(fn ($l) => $l + ['gl_account_id' => Accounts::id('marketing_expense')], $data['lines']);
        $bill = $payables->saveBill([
            'supplier_id' => $supplier->id, 'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
            'bill_date' => $data['bill_date'], 'due_date' => $data['due_date'], 'source_system' => $key->system,
            'source_reference' => $data['source_reference'], 'notes' => 'Received from '.$key->system.' via API',
        ], $lines);
        Audit::log('api.vendor_bill', $bill, 'Vendor bill received via API key '.$key->key_prefix.'…');

        return response()->json(['number' => $bill->number, 'status' => $bill->status], 201);
    }

    private function key(Request $request, ?string $scope = null): IntegrationKey
    {
        $plain = (string) $request->header('X-Finance-Key');
        $key = $plain !== '' ? IntegrationKey::where('key_hash', hash('sha256', $plain))->where('is_active', true)->first() : null;
        abort_unless($key, 401, 'Missing or invalid X-Finance-Key.');
        abort_if($scope && ! in_array($scope, $key->scopes ?? [], true), 403, 'This key is not allowed to '.$scope.'.');
        $key->forceFill(['last_used_at' => now()])->save();

        return $key;
    }
}
