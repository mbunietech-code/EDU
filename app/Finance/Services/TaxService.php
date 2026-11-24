<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\BillLine;
use App\Finance\Models\DocumentLine;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\StatutoryReturn;
use App\Finance\Models\TaxObligation;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Tax & compliance (blueprint p.17). Rates live in finance_tax_codes and are
 * set by Finance with a qualified local accountant; nothing is hard-coded.
 * Filing here is a record of a filing made on the authority's portal.
 */
class TaxService
{
    public const LIABILITY_KEYS = [
        'vat' => 'vat_output', 'withholding' => 'wht_payable', 'paye' => 'paye_payable', 'nssf' => 'nssf_payable',
        'sdl' => 'sdl_payable', 'wcf' => 'wcf_payable',
    ];

    public function __construct(private LedgerService $ledger, private ApprovalService $approvals, private MoneyService $money)
    {
    }

    /** Suggested amount for a tax type and period, from the ledger. */
    public function suggestedAmount(string $type, string $from, string $to): float
    {
        return match ($type) {
            'vat' => Money::round(max(0, -($this->ledger->movements($from, $to, [Accounts::id('vat_output')])[Accounts::id('vat_output')] ?? 0)
                - ($this->ledger->movements($from, $to, [Accounts::id('vat_input')])[Accounts::id('vat_input')] ?? 0))),
            'withholding' => Money::round(-($this->ledger->movements($from, $to, [Accounts::id('wht_payable')])[Accounts::id('wht_payable')] ?? 0)),
            'paye', 'nssf', 'sdl', 'wcf' => Money::round((float) StatutoryReturn::where('type', $type)
                ->whereHas('period', fn ($q) => $q->whereBetween('period_month', [$from, $to]))->sum('amount')),
            default => 0.0,
        };
    }

    /** Sales and purchase tax lines for the period (the tax register). */
    public function register(string $from, string $to): array
    {
        $sales = DocumentLine::query()->where('document_type', 'invoice')->where('tax_amount', '>', 0)
            ->join('finance_invoices as i', 'i.id', '=', 'finance_document_lines.document_id')
            ->whereNotIn('i.status', ['draft', 'void'])->whereBetween('i.issue_date', [$from, $to])
            ->select('finance_document_lines.*', 'i.number as doc_number', 'i.issue_date as doc_date')->orderBy('i.issue_date')->get();
        $purchases = BillLine::query()->where(fn ($q) => $q->where('tax_amount', '>', 0)->orWhere('withholding_amount', '>', 0))
            ->join('finance_bills as b', 'b.id', '=', 'finance_bill_lines.bill_id')
            ->whereIn('b.status', ['approved', 'partially_paid', 'paid'])->whereBetween('b.bill_date', [$from, $to])
            ->select('finance_bill_lines.*', 'b.number as doc_number', 'b.bill_date as doc_date')->orderBy('b.bill_date')->get();

        return [
            'sales' => $sales, 'purchases' => $purchases,
            'output_vat' => Money::round($sales->sum('tax_amount')),
            'input_vat' => Money::round($purchases->sum('tax_amount')),
            'withholding' => Money::round($purchases->sum('withholding_amount')),
        ];
    }

    public function create(array $data): TaxObligation
    {
        $o = TaxObligation::create([
            'tax_type' => $data['tax_type'], 'authority' => $data['authority'], 'period_label' => $data['period_label'],
            'period_start' => $data['period_start'], 'period_end' => $data['period_end'], 'due_date' => $data['due_date'],
            'amount' => Money::round($data['amount'] ?? 0), 'status' => 'draft', 'notes' => $data['notes'] ?? null,
            'liability_account_id' => isset(self::LIABILITY_KEYS[$data['tax_type']]) ? Accounts::id(self::LIABILITY_KEYS[$data['tax_type']]) : null,
        ]);
        Audit::log('tax.created', $o, 'Tax obligation created: '.$o->approvalTitle());

        return $o;
    }

    public function prepare(TaxObligation $o, float $amount, ?string $notes): void
    {
        if (! in_array($o->status, ['draft', 'prepared', 'returned'], true)) {
            throw new FinanceException('This obligation is past preparation.');
        }
        $o->update(['amount' => Money::round($amount), 'notes' => $notes ?? $o->notes, 'status' => 'prepared', 'prepared_by' => auth()->id()]);
        Audit::log('tax.prepared', $o, 'Tax schedule prepared: '.$o->approvalTitle().' · '.Money::format($amount));
    }

    public function verify(TaxObligation $o): void
    {
        if ($o->status !== 'prepared') {
            throw new FinanceException('Prepare the schedule before verifying it.');
        }
        if ((int) $o->prepared_by === (int) auth()->id()) {
            Audit::exception('self_verification_blocked', 'Tax schedule self-verification blocked: '.$o->approvalTitle(), $o);
            throw new FinanceException('Someone other than the preparer must verify the schedule.');
        }
        $o->update(['status' => 'verified', 'verified_by' => auth()->id()]);
        Audit::log('tax.verified', $o, 'Tax schedule verified: '.$o->approvalTitle());
        $this->approvals->submit($o, (float) $o->amount);
    }

    public function approved(TaxObligation $o, Approval $a): void
    {
        $o->update(['status' => 'approved', 'approved_by' => $a->decided_by]);
    }

    /** Records that the return was filed on the authority's system (reference + evidence). */
    public function markFiled(TaxObligation $o, string $reference): void
    {
        if ($o->status !== 'approved') {
            throw new FinanceException('The filing record must be approved first.');
        }
        $o->update(['status' => 'filed', 'filing_reference' => $reference, 'filed_at' => now()]);
        Audit::log('tax.filed', $o, 'Filing recorded: '.$o->approvalTitle().' ref '.$reference);
    }

    public function pay(TaxObligation $o, int $moneyAccountId, string $date, ?string $reference): void
    {
        if (! in_array($o->status, ['filed', 'approved'], true)) {
            throw new FinanceException('Only approved or filed obligations can be paid.');
        }
        if (! $o->liability_account_id) {
            throw new FinanceException('Set the liability account for this tax type first.');
        }
        $bank = MoneyAccount::findOrFail($moneyAccountId);
        $this->money->assertLinked($bank);
        if ($this->money->balance($bank) + Money::EPSILON < (float) $o->amount) {
            throw new FinanceException('Not enough money in '.$bank->name.'.');
        }
        DB::transaction(function () use ($o, $bank, $date, $reference) {
            $lines = [['account' => $bank->gl_account_id, 'credit' => (float) $o->amount, 'money_account_id' => $bank->id]];
            if ($o->tax_type === 'vat') {
                // Settle VAT: clear output and input for the period; the difference is the payment.
                $out = -($this->ledger->movements($o->period_start->toDateString(), $o->period_end->toDateString(), [Accounts::id('vat_output')])[Accounts::id('vat_output')] ?? 0);
                $in = $this->ledger->movements($o->period_start->toDateString(), $o->period_end->toDateString(), [Accounts::id('vat_input')])[Accounts::id('vat_input')] ?? 0;
                if (Money::equals($out - $in, (float) $o->amount) && $out > 0) {
                    $lines[] = ['account' => Accounts::id('vat_output'), 'debit' => Money::round($out)];
                    $lines[] = ['account' => Accounts::id('vat_input'), 'credit' => Money::round($in)];
                } else {
                    $lines[] = ['account' => $o->liability_account_id, 'debit' => (float) $o->amount];
                }
            } else {
                $lines[] = ['account' => $o->liability_account_id, 'debit' => (float) $o->amount];
            }
            $je = $this->ledger->post([
                'date' => $date, 'memo' => 'Tax payment: '.$o->approvalTitle(), 'source_type' => 'tax_payment', 'source_id' => $o->id, 'reference' => $reference,
            ], $lines);
            $o->update(['status' => 'paid', 'money_account_id' => $bank->id, 'journal_entry_id' => $je->id]);
        });
    }
}
