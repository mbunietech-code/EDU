<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\Expense;
use App\Finance\Models\ExpenseCategory;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\RecurringExpense;
use App\Finance\Models\TaxCode;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;
use App\Finance\Support\Numbering;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Operating costs and staff claims (blueprint p.11). */
class ExpenseService
{
    public function __construct(
        private LedgerService $ledger,
        private ApprovalService $approvals,
        private MoneyService $money,
        private AttachmentService $files,
    ) {
    }

    public function save(array $data, ?UploadedFile $receipt = null, ?Expense $e = null): Expense
    {
        if ($e && ! in_array($e->status, ['draft', 'returned'], true)) {
            throw new FinanceException('Only draft or returned expenses can be edited.');
        }
        $cat = ExpenseCategory::findOrFail($data['expense_category_id']);
        $mode = $data['payment_mode'];
        if ($mode === 'paid') {
            if (empty($data['money_account_id'])) {
                throw new FinanceException('Choose the account the expense was paid from.');
            }
            $this->money->assertLinked(MoneyAccount::findOrFail($data['money_account_id']));
        }
        $net = Money::round($data['amount']);
        $tax = ! empty($data['tax_code_id']) ? TaxCode::findOrFail($data['tax_code_id'])->amountOn($net) : 0.0;

        return DB::transaction(function () use ($data, $cat, $mode, $net, $tax, $receipt, $e) {
            $e ??= new Expense(['number' => Numbering::next('EXP'), 'created_by' => auth()->id(), 'status' => 'draft']);
            $e->fill([
                'label' => $data['label'],
                'amount' => $net,
                'tax_code_id' => $data['tax_code_id'] ?? null ?: null,
                'tax_amount' => $tax,
                'category' => $cat->name,
                'expense_category_id' => $cat->id,
                'gl_account_id' => $cat->gl_account_id,
                'expense_type' => $mode === 'claim' ? 'staff_claim' : 'operating',
                'payment_mode' => $mode,
                'money_account_id' => $mode === 'paid' ? $data['money_account_id'] : null,
                'claimant_user_id' => $mode === 'claim' ? ($data['claimant_user_id'] ?? auth()->id()) : null,
                'finance_department_id' => $data['finance_department_id'] ?? null,
                'spent_at' => $data['spent_at'],
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'] ?? null,
            ])->save();
            $this->files->store($e, $receipt);
            Audit::log('expense.saved', $e, "Expense {$e->number} saved · ".Money::format($net + $tax));

            return $e;
        });
    }

    public function submit(Expense $e): void
    {
        if (! in_array($e->status, ['draft', 'returned'], true)) {
            throw new FinanceException('This expense has already been submitted.');
        }
        if ($e->expenseCategory?->requires_receipt && ! $e->hasReceipt()) {
            throw new FinanceException('Attach the receipt first: the “'.$e->expenseCategory->name.'” category requires one.');
        }
        $this->approvals->submit($e, (float) $e->amount + (float) $e->tax_amount);
    }

    /** A second person confirms the receipt matches the claim. */
    public function verifyReceipt(Expense $e): void
    {
        if (! $e->hasReceipt()) {
            throw new FinanceException('There is no receipt to verify.');
        }
        if ((int) $e->created_by === (int) auth()->id() || (int) $e->claimant_user_id === (int) auth()->id()) {
            Audit::exception('self_verification_blocked', 'Receipt self-verification blocked on '.$e->number, $e);
            throw new FinanceException('Someone other than the person who recorded the expense must verify the receipt.');
        }
        $e->update(['receipt_verified_by' => auth()->id(), 'receipt_verified_at' => now()]);
        Audit::log('expense.receipt_verified', $e, "Receipt verified on {$e->number}");
    }

    /** Approval handler. */
    public function approved(Expense $e, Approval $a): void
    {
        $gross = Money::round((float) $e->amount + (float) $e->tax_amount);
        $lines = [
            ['account' => $e->gl_account_id, 'debit' => (float) $e->amount, 'description' => $e->label, 'department_id' => $e->finance_department_id],
            ['account' => Accounts::id('vat_input'), 'debit' => (float) $e->tax_amount, 'description' => 'VAT input: '.$e->label],
        ];
        if ($e->payment_mode === 'paid') {
            $bank = $e->moneyAccount;
            if ($this->money->balance($bank) + Money::EPSILON < $gross) {
                throw new FinanceException('Not enough money in '.$bank->name.' to post this expense.');
            }
            $lines[] = ['account' => $bank->gl_account_id, 'credit' => $gross, 'money_account_id' => $bank->id];
        } else {
            $lines[] = ['account' => Accounts::id('claims_payable'), 'credit' => $gross, 'party_type' => 'staff', 'party_id' => $e->claimant_user_id];
        }
        $je = $this->ledger->post([
            'date' => $e->spent_at, 'memo' => ($e->payment_mode === 'claim' ? 'Staff claim ' : 'Expense ').$e->number.': '.$e->label,
            'source_type' => 'expense', 'source_id' => $e->id, 'reference' => $e->reference, 'approved_by' => $a->decided_by,
        ], $lines);
        $e->update([
            'status' => $e->payment_mode === 'paid' ? 'paid' : 'approved',
            'approved_by' => $a->decided_by, 'approved_at' => now(), 'journal_entry_id' => $je->id,
        ]);
    }

    /** Pays an approved staff claim: Dr claims payable, Cr bank. */
    public function reimburse(Expense $e, int $moneyAccountId, string $date, ?string $reference): void
    {
        if ($e->payment_mode !== 'claim' || $e->status !== 'approved') {
            throw new FinanceException('Only approved staff claims waiting for reimbursement can be paid.');
        }
        $bank = MoneyAccount::findOrFail($moneyAccountId);
        $this->money->assertLinked($bank);
        $gross = Money::round((float) $e->amount + (float) $e->tax_amount);
        if ($this->money->balance($bank) + Money::EPSILON < $gross) {
            throw new FinanceException('Not enough money in '.$bank->name.'.');
        }
        $je = $this->ledger->post([
            'date' => $date, 'memo' => 'Reimbursement of claim '.$e->number, 'source_type' => 'expense_payment', 'source_id' => $e->id, 'reference' => $reference,
        ], [
            ['account' => Accounts::id('claims_payable'), 'debit' => $gross, 'party_type' => 'staff', 'party_id' => $e->claimant_user_id],
            ['account' => $bank->gl_account_id, 'credit' => $gross, 'money_account_id' => $bank->id],
        ]);
        $e->update(['status' => 'paid', 'payment_journal_id' => $je->id, 'money_account_id' => $bank->id]);
    }

    /** Creates draft expenses for every recurring template that is due. */
    public function generateRecurring(): int
    {
        $n = 0;
        foreach (RecurringExpense::where('is_active', true)->get() as $r) {
            $guard = 0;
            while ($r->isDue() && $guard++ < 12) {
                $exp = $this->save([
                    'label' => $r->label.' ('.$r->next_due_on->format('M Y').')',
                    'amount' => $r->amount,
                    'expense_category_id' => $r->expense_category_id,
                    'payment_mode' => 'paid',
                    'money_account_id' => $r->money_account_id,
                    'finance_department_id' => $r->finance_department_id,
                    'spent_at' => $r->next_due_on->toDateString(),
                    'description' => 'Generated from recurring expense #'.$r->id,
                ]);
                $exp->update(['recurring_expense_id' => $r->id]);
                $r->update(['next_due_on' => $r->nextDateAfter($r->next_due_on)->toDateString()]);
                $r->refresh();
                $n++;
            }
        }
        if ($n) {
            Audit::log('expense.recurring_generated', null, "{$n} recurring expense draft(s) generated");
        }

        return $n;
    }
}
