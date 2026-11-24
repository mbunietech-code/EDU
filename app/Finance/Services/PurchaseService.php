<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\Bill;
use App\Finance\Models\GoodsReceipt;
use App\Finance\Models\PurchaseOrder;
use App\Finance\Models\PurchaseOrderLine;
use App\Finance\Models\PurchaseRequest;
use App\Finance\Models\PurchaseRequestItem;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;
use App\Finance\Support\Numbering;
use Illuminate\Support\Facades\DB;

/**
 * Purchase-to-pay (blueprint p.08): request → approval → purchase order →
 * approval → goods/services receipt → supplier bill → payment batch.
 */
class PurchaseService
{
    public function __construct(private ApprovalService $approvals)
    {
    }

    public function saveRequest(array $data, array $items, ?PurchaseRequest $pr = null): PurchaseRequest
    {
        if ($pr && ! in_array($pr->status, ['draft', 'returned'], true)) {
            throw new FinanceException('Only draft or returned requests can be edited.');
        }
        $rows = [];
        $total = 0.0;
        foreach ($items as $i) {
            if (trim((string) ($i['description'] ?? '')) === '') {
                continue;
            }
            $qty = max(0.01, (float) ($i['quantity'] ?? 1));
            $cost = max(0, (float) ($i['unit_cost'] ?? 0));
            $rows[] = ['description' => $i['description'], 'quantity' => $qty, 'unit_cost' => $cost, 'line_total' => Money::round($qty * $cost)];
            $total += $qty * $cost;
        }
        if (! $rows) {
            throw new FinanceException('Add at least one item.');
        }

        return DB::transaction(function () use ($data, $rows, $total, $pr) {
            $pr ??= new PurchaseRequest(['number' => Numbering::next('PR'), 'requested_by' => auth()->id(), 'status' => 'draft']);
            $pr->fill([
                'title' => $data['title'],
                'finance_department_id' => $data['finance_department_id'] ?? null,
                'supplier_id' => $data['supplier_id'] ?? null,
                'needed_by' => $data['needed_by'] ?? null,
                'justification' => $data['justification'] ?? null,
                'estimated_total' => Money::round($total),
            ])->save();
            $pr->items()->delete();
            foreach ($rows as $r) {
                PurchaseRequestItem::create($r + ['purchase_request_id' => $pr->id]);
            }
            Audit::log('purchase_request.saved', $pr, "Purchase request {$pr->number} saved · ".Money::format($total));

            return $pr;
        });
    }

    public function submitRequest(PurchaseRequest $pr): void
    {
        if (! in_array($pr->status, ['draft', 'returned'], true)) {
            throw new FinanceException('This request has already been submitted.');
        }
        $this->approvals->submit($pr, (float) $pr->estimated_total);
    }

    public function requestApproved(PurchaseRequest $pr, Approval $a): void
    {
        $pr->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now()]);
    }

    public function saveOrder(array $data, array $lines, ?PurchaseOrder $po = null): PurchaseOrder
    {
        if ($po && ! in_array($po->status, ['draft', 'returned'], true)) {
            throw new FinanceException('Only draft or returned purchase orders can be edited.');
        }
        if (! empty($data['purchase_request_id'])) {
            $pr = PurchaseRequest::findOrFail($data['purchase_request_id']);
            if ($pr->status !== 'approved' && $pr->status !== 'ordered') {
                throw new FinanceException('The purchase request must be approved before ordering.');
            }
        }
        $calc = DocumentMath::compute($lines, 'unit_cost');

        return DB::transaction(function () use ($data, $calc, $po) {
            $po ??= new PurchaseOrder(['number' => Numbering::next('PO'), 'created_by' => auth()->id(), 'status' => 'draft']);
            $po->fill([
                'purchase_request_id' => $data['purchase_request_id'] ?? null,
                'supplier_id' => $data['supplier_id'],
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'subtotal' => $calc['subtotal'],
                'tax_total' => $calc['tax'],
                'total' => Money::round($calc['subtotal'] + $calc['tax']),
            ])->save();
            $po->lines()->delete();
            foreach ($calc['lines'] as $l) {
                PurchaseOrderLine::create([
                    'purchase_order_id' => $po->id, 'description' => $l['description'], 'gl_account_id' => $l['gl_account_id'] ?? null,
                    'quantity' => $l['quantity'], 'unit_cost' => $l['unit_cost'], 'tax_code_id' => ($l['tax_code_id'] ?? null) ?: null,
                    'tax_amount' => $l['tax_amount'], 'line_total' => $l['line_total'],
                ]);
            }
            if ($po->purchase_request_id) {
                PurchaseRequest::whereKey($po->purchase_request_id)->update(['status' => 'ordered']);
            }
            Audit::log('purchase_order.saved', $po, "Purchase order {$po->number} saved · ".Money::format($po->total));

            return $po;
        });
    }

    public function submitOrder(PurchaseOrder $po): void
    {
        if (! in_array($po->status, ['draft', 'returned'], true)) {
            throw new FinanceException('This purchase order has already been submitted.');
        }
        $this->approvals->submit($po, (float) $po->total, 'Purchase order '.$po->number.' · '.$po->supplier->name);
    }

    public function orderApproved(PurchaseOrder $po, Approval $a): void
    {
        $po->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now()]);
    }

    /** @param array<int,float> $quantities po_line_id => quantity received now */
    public function receive(PurchaseOrder $po, array $quantities, string $date, ?string $notes): GoodsReceipt
    {
        if (! in_array($po->status, ['approved', 'partially_received'], true)) {
            throw new FinanceException('Goods can only be received on an approved purchase order.');
        }

        return DB::transaction(function () use ($po, $quantities, $date, $notes) {
            $rows = [];
            foreach ($po->lines as $line) {
                $q = Money::round($quantities[$line->id] ?? 0);
                if ($q <= 0) {
                    continue;
                }
                $remaining = (float) $line->quantity - (float) $line->received_quantity;
                if ($q > $remaining + Money::EPSILON) {
                    throw new FinanceException("Cannot receive more than ordered for “{$line->description}” (remaining {$remaining}).");
                }
                $line->increment('received_quantity', $q);
                $rows[] = ['po_line_id' => $line->id, 'quantity' => $q];
            }
            if (! $rows) {
                throw new FinanceException('Enter at least one received quantity.');
            }
            $grn = GoodsReceipt::create([
                'number' => Numbering::next('GRN'), 'purchase_order_id' => $po->id, 'received_on' => $date,
                'notes' => $notes, 'lines' => $rows, 'received_by' => auth()->id(),
            ]);
            $po->refresh();
            $po->update(['status' => $po->isFullyReceived() ? 'received' : 'partially_received']);
            Audit::log('purchase_order.received', $po, "Goods/services received on {$po->number} ({$grn->number})");

            return $grn;
        });
    }

    /** Creates a draft supplier bill from what was received on the order. */
    public function billFromOrder(PurchaseOrder $po): Bill
    {
        if (! in_array($po->status, ['received', 'partially_received'], true)) {
            throw new FinanceException('Receive the goods or services before posting the bill.');
        }
        $billed = $po->bills()->whereNotIn('status', ['void', 'rejected'])->count();
        if ($billed && $po->status === 'billed') {
            throw new FinanceException('This order has already been billed.');
        }
        $lines = $po->lines->filter(fn ($l) => (float) $l->received_quantity > 0)->map(fn ($l) => [
            'description' => $l->description,
            'gl_account_id' => $l->gl_account_id,
            'quantity' => (float) $l->received_quantity,
            'unit_cost' => (float) $l->unit_cost,
            'tax_code_id' => $l->tax_code_id,
        ])->values()->all();

        $bill = app(PayablesService::class)->saveBill([
            'supplier_id' => $po->supplier_id,
            'purchase_order_id' => $po->id,
            'bill_date' => today()->toDateString(),
            'due_date' => today()->addDays($po->supplier->payment_terms_days ?? 30)->toDateString(),
            'notes' => 'From purchase order '.$po->number,
        ], $lines);
        $po->update(['status' => 'billed']);

        return $bill;
    }
}
