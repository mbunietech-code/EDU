<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\Bill;
use App\Finance\Models\BillLine;
use App\Finance\Models\BillPayment;
use App\Finance\Models\GlAccount;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\PaymentBatch;
use App\Finance\Models\Supplier;
use App\Finance\Models\SupplierBankChange;
use App\Finance\Models\TaxCode;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;
use App\Finance\Support\Numbering;
use Illuminate\Support\Facades\DB;

/** Creditors: suppliers, bills, payment batches (blueprint p.07–08). */
class PayablesService
{
    public function __construct(private LedgerService $ledger, private ApprovalService $approvals, private MoneyService $money)
    {
    }

    public function saveSupplier(array $data, ?Supplier $s = null): Supplier
    {
        $fields = ['name', 'contact_person', 'phone', 'email', 'tin', 'vrn', 'address', 'payment_terms_days', 'default_expense_account_id', 'status', 'notes'];
        $isNew = ! $s;
        $s ??= new Supplier(['code' => $this->nextSupplierCode(), 'created_by' => auth()->id()]);
        $s->fill(array_intersect_key($data, array_flip($fields)))->save();
        Audit::log($isNew ? 'supplier.created' : 'supplier.updated', $s, 'Supplier '.($isNew ? 'created' : 'updated').': '.$s->name);

        // Bank details are never written directly: they go through maker-checker.
        if (! empty($data['bank_account_number']) || ! empty($data['mobile_money']) || ! empty($data['bank_name'])) {
            $this->requestBankChange($s, $data);
        }

        return $s;
    }

    public function requestBankChange(Supplier $s, array $data): SupplierBankChange
    {
        return DB::transaction(function () use ($s, $data) {
            SupplierBankChange::where('supplier_id', $s->id)->where('status', 'pending_approval')->get()
                ->each(function ($old) {
                    $old->update(['status' => 'cancelled']);
                    $old->approvals()->where('status', 'pending')->update(['status' => 'cancelled', 'comment' => 'Replaced by a newer request']);
                });
            $change = SupplierBankChange::create([
                'supplier_id' => $s->id,
                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,
                'bank_account_name' => $data['bank_account_name'] ?? null,
                'mobile_money' => $data['mobile_money'] ?? null,
                'reason' => $data['bank_change_reason'] ?? 'Supplier payment details',
                'status' => 'draft',
                'requested_by' => auth()->id(),
            ]);
            $this->approvals->submit($change, 0);

            return $change;
        });
    }

    public function bankChangeApproved(SupplierBankChange $c, Approval $a): void
    {
        $c->supplier->update([
            'bank_name' => $c->bank_name,
            'bank_account_number' => $c->bank_account_number,
            'bank_account_name' => $c->bank_account_name,
            'mobile_money' => $c->mobile_money,
        ]);
        $c->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now()]);
    }

    public function saveBill(array $data, array $lines, ?Bill $bill = null): Bill
    {
        if ($bill && ! in_array($bill->status, ['draft', 'returned'], true)) {
            throw new FinanceException('Only draft or returned bills can be edited.');
        }
        foreach ($lines as $i => $l) {
            if (trim((string) ($l['description'] ?? '')) !== '' && empty($l['gl_account_id'])) {
                throw new FinanceException('Pick an expense account for line '.($i + 1).'.');
            }
        }
        $calc = DocumentMath::compute($lines, 'unit_cost');
        $total = Money::round($calc['subtotal'] + $calc['tax'] - $calc['withholding']);

        return DB::transaction(function () use ($data, $calc, $total, $bill) {
            $isNew = ! $bill;
            $bill ??= new Bill(['number' => Numbering::next('BILL'), 'created_by' => auth()->id(), 'status' => 'draft']);
            $bill->fill([
                'supplier_id' => $data['supplier_id'],
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'purchase_order_id' => $data['purchase_order_id'] ?? $bill->purchase_order_id,
                'finance_department_id' => $data['finance_department_id'] ?? null,
                'bill_date' => $data['bill_date'],
                'due_date' => $data['due_date'],
                'notes' => $data['notes'] ?? null,
                'source_system' => $data['source_system'] ?? $bill->source_system,
                'source_reference' => $data['source_reference'] ?? $bill->source_reference,
                'subtotal' => $calc['subtotal'],
                'tax_total' => $calc['tax'],
                'withholding_total' => $calc['withholding'],
                'total' => $total,
            ])->save();
            $bill->lines()->delete();
            foreach ($calc['lines'] as $l) {
                BillLine::create([
                    'bill_id' => $bill->id, 'description' => $l['description'], 'gl_account_id' => $l['gl_account_id'],
                    'quantity' => $l['quantity'], 'unit_cost' => $l['unit_cost'], 'tax_code_id' => ($l['tax_code_id'] ?? null) ?: null,
                    'tax_amount' => $l['tax_amount'], 'withholding_code_id' => $l['withholding_code_id'] ?? null ?: null,
                    'withholding_amount' => $l['withholding_amount'], 'line_total' => $l['line_total'],
                ]);
            }
            Audit::log($isNew ? 'bill.created' : 'bill.updated', $bill, "Bill {$bill->number} saved · ".Money::format($total));

            return $bill;
        });
    }

    public function submitBill(Bill $bill): void
    {
        if (! in_array($bill->status, ['draft', 'returned'], true)) {
            throw new FinanceException('This bill has already been submitted.');
        }
        $this->approvals->submit($bill, (float) $bill->total);
    }

    /** Approval handler: Dr expense lines + VAT input, Cr AP (and WHT payable). */
    public function billApproved(Bill $bill, Approval $a): void
    {
        $lines = [];
        foreach ($bill->lines as $l) {
            $lines[] = ['account' => $l->gl_account_id, 'debit' => (float) $l->line_total, 'description' => $l->description,
                'department_id' => $bill->finance_department_id, 'party_type' => 'supplier', 'party_id' => $bill->supplier_id];
            if ((float) $l->tax_amount > 0) {
                $lines[] = ['account' => $this->taxAccount($l->tax_code_id, 'vat_input'), 'debit' => (float) $l->tax_amount, 'description' => 'VAT input: '.$l->description];
            }
            if ((float) $l->withholding_amount > 0) {
                $lines[] = ['account' => $this->taxAccount($l->withholding_code_id, 'wht_payable'), 'credit' => (float) $l->withholding_amount, 'description' => 'Withholding tax: '.$l->description];
            }
        }
        $lines[] = ['account' => Accounts::id('ap'), 'credit' => (float) $bill->total, 'description' => 'Bill '.$bill->number,
            'party_type' => 'supplier', 'party_id' => $bill->supplier_id];

        $je = $this->ledger->post([
            'date' => $bill->bill_date, 'memo' => 'Supplier bill '.$bill->number.' · '.$bill->supplier->name,
            'source_type' => 'bill', 'source_id' => $bill->id, 'reference' => $bill->supplier_invoice_number, 'approved_by' => $a->decided_by,
        ], $lines);

        $bill->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now(), 'journal_entry_id' => $je->id]);
    }

    public function voidBill(Bill $bill, string $reason): void
    {
        if ((float) $bill->amount_paid > 0 || $bill->payments()->where('status', 'scheduled')->exists()) {
            throw new FinanceException('A bill with payments or scheduled payments cannot be voided.');
        }
        DB::transaction(function () use ($bill, $reason) {
            if ($bill->journal && $bill->journal->isPosted()) {
                $this->ledger->reverse($bill->journal, 'Bill voided: '.$reason);
            }
            $bill->approvals()->where('status', 'pending')->update(['status' => 'cancelled', 'comment' => 'Bill voided']);
            $bill->update(['status' => 'void', 'notes' => trim(($bill->notes ?? '')."\nVoided: ".$reason)]);
            Audit::log('bill.voided', $bill, "Bill {$bill->number} voided: {$reason}");
        });
    }

    /**
     * @param  array<int,float>  $amounts  bill_id => amount to pay
     */
    public function createBatch(int $moneyAccountId, string $date, array $amounts, ?string $notes): PaymentBatch
    {
        $account = MoneyAccount::findOrFail($moneyAccountId);
        $this->money->assertLinked($account);
        $amounts = array_filter(array_map(fn ($v) => Money::round($v), $amounts), fn ($v) => $v > 0);
        if (! $amounts) {
            throw new FinanceException('Choose at least one bill and an amount to pay.');
        }

        return DB::transaction(function () use ($account, $date, $amounts, $notes) {
            $batch = PaymentBatch::create([
                'number' => Numbering::next('PAY'), 'money_account_id' => $account->id, 'payment_date' => $date,
                'notes' => $notes, 'status' => 'draft', 'created_by' => auth()->id(),
            ]);
            $total = 0;
            foreach ($amounts as $billId => $amount) {
                $bill = Bill::lockForUpdate()->findOrFail($billId);
                if (! in_array($bill->status, Bill::OPEN_STATUSES, true)) {
                    throw new FinanceException("Bill {$bill->number} is not approved for payment.");
                }
                $free = $bill->balance() - $bill->scheduledAmount();
                if ($amount > $free + Money::EPSILON) {
                    throw new FinanceException("Bill {$bill->number}: amount is more than what is left to pay (".Money::format($free).').');
                }
                BillPayment::create([
                    'bill_id' => $bill->id, 'payment_batch_id' => $batch->id, 'money_account_id' => $account->id,
                    'amount' => $amount, 'status' => 'scheduled', 'created_by' => auth()->id(),
                ]);
                $total += $amount;
            }
            $batch->update(['total' => Money::round($total)]);
            $this->approvals->submit($batch, $total, 'Payment batch '.$batch->number.' · '.count($amounts).' bill(s) from '.$account->name);

            return $batch->fresh();
        });
    }

    public function batchApproved(PaymentBatch $batch, Approval $a): void
    {
        $batch->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now()]);
    }

    /**
     * Records that the approved batch was paid. The actual bank / mobile money
     * transfer happens outside this system in the local build.
     */
    public function releaseBatch(PaymentBatch $batch, ?string $reference): void
    {
        if ($batch->status !== 'approved') {
            throw new FinanceException('Only an approved payment batch can be released.');
        }
        $account = $batch->moneyAccount;
        if ($this->money->balance($account) + Money::EPSILON < (float) $batch->total) {
            throw new FinanceException('Not enough money in '.$account->name.' (balance '.Money::format($this->money->balance($account)).').');
        }

        DB::transaction(function () use ($batch, $account, $reference) {
            foreach ($batch->payments()->where('status', 'scheduled')->get() as $p) {
                $bill = $p->bill;
                $je = $this->ledger->post([
                    'date' => $batch->payment_date, 'memo' => 'Payment of bill '.$bill->number.' · '.$bill->supplier->name,
                    'source_type' => 'bill_payment', 'source_id' => $p->id, 'reference' => $reference ?: $batch->number,
                    'approved_by' => $batch->approved_by,
                ], [
                    ['account' => Accounts::id('ap'), 'debit' => (float) $p->amount, 'party_type' => 'supplier', 'party_id' => $bill->supplier_id],
                    ['account' => $account->gl_account_id, 'credit' => (float) $p->amount, 'money_account_id' => $account->id],
                ]);
                $p->update(['status' => 'paid', 'paid_on' => $batch->payment_date, 'reference' => $reference, 'journal_entry_id' => $je->id]);
                $bill->increment('amount_paid', (float) $p->amount);
                $bill->refresh();
                $bill->update(['status' => $bill->balance() <= Money::EPSILON ? 'paid' : 'partially_paid']);
            }
            $batch->update(['status' => 'released', 'released_by' => auth()->id(), 'released_at' => now()]);
            Audit::log('payment_batch.released', $batch, "Payment batch {$batch->number} released · ".Money::format($batch->total));
        });
    }

    private function taxAccount(?int $taxCodeId, string $fallbackKey): int
    {
        $code = $taxCodeId ? TaxCode::find($taxCodeId) : null;

        return $code?->gl_account_id ?: Accounts::id($fallbackKey);
    }

    private function nextSupplierCode(): string
    {
        $n = (int) Supplier::max('id') + 1;
        do {
            $code = 'SUP-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (Supplier::where('code', $code)->exists());

        return $code;
    }

    public function expenseAccounts()
    {
        return GlAccount::postable()->whereIn('type', ['expense', 'asset'])->get();
    }
}
