<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\CapitalEntry;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\MoneyAccount;
use App\Finance\Support\Accounts;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Owner contributions, withdrawals and loans (blueprint p.05). */
class CapitalService
{
    public function __construct(
        private LedgerService $ledger,
        private ApprovalService $approvals,
        private MoneyService $money,
        private AttachmentService $files,
    ) {
    }

    public function create(array $data, ?UploadedFile $evidence = null): CapitalEntry
    {
        $type = $data['movement_type'];
        if (! in_array($type, ['contribution', 'withdrawal', 'loan'], true)) {
            throw new FinanceException('Choose contribution, withdrawal or loan.');
        }
        $account = MoneyAccount::findOrFail($data['money_account_id']);
        $this->money->assertLinked($account);
        if ($type === 'withdrawal' && $this->money->balance($account) + Money::EPSILON < (float) $data['amount']) {
            throw new FinanceException('Not enough money in '.$account->name.' for this withdrawal.');
        }

        return DB::transaction(function () use ($data, $type, $evidence) {
            $entry = CapitalEntry::create([
                'movement_type' => $type,
                'label' => $data['label'],
                'amount' => Money::round($data['amount']),
                'received_at' => $data['received_at'],
                'source' => $data['owner_name'] ?: ($type === 'loan' ? 'Lender' : 'Owner'),
                'owner_name' => $data['owner_name'] ?? null,
                'control_number' => $data['control_number'] ?? null,
                'is_loan' => $type === 'loan',
                'money_account_id' => $data['money_account_id'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);
            $this->files->store($entry, $evidence);
            $this->approvals->submit($entry, (float) $entry->amount);

            return $entry->fresh();
        });
    }

    /** Approval handler: post to the ledger. */
    public function approved(CapitalEntry $entry, Approval $approval): void
    {
        $bank = $entry->moneyAccount;
        $amount = (float) $entry->amount;
        $lines = match ($entry->movement_type) {
            'contribution' => [
                ['account' => $bank->gl_account_id, 'debit' => $amount, 'money_account_id' => $bank->id],
                ['account' => Accounts::id('owner_capital'), 'credit' => $amount],
            ],
            'loan' => [
                ['account' => $bank->gl_account_id, 'debit' => $amount, 'money_account_id' => $bank->id],
                ['account' => Accounts::id('loans_payable'), 'credit' => $amount],
            ],
            'withdrawal' => [
                ['account' => Accounts::id('drawings'), 'debit' => $amount],
                ['account' => $bank->gl_account_id, 'credit' => $amount, 'money_account_id' => $bank->id],
            ],
            default => throw new FinanceException('Unsupported capital movement.'),
        };
        if ($entry->movement_type === 'withdrawal' && $this->money->balance($bank) + Money::EPSILON < $amount) {
            throw new FinanceException('Not enough money in '.$bank->name.' to approve this withdrawal.');
        }

        $je = $this->ledger->post([
            'date' => $entry->received_at, 'memo' => $entry->movementLabel().': '.$entry->label,
            'source_type' => 'capital', 'source_id' => $entry->id, 'reference' => $entry->reference, 'approved_by' => $approval->decided_by,
        ], $lines);

        $entry->update(['status' => 'posted', 'journal_entry_id' => $je->id, 'approved_by' => $approval->decided_by, 'approved_at' => now()]);
    }

    /** A loan repayment is a payment: it goes through journal approval (maker-checker). */
    public function requestRepayment(CapitalEntry $loan, array $data): JournalEntry
    {
        if ($loan->movement_type !== 'loan' && ! $loan->is_loan) {
            throw new FinanceException('Repayments can only be recorded against a loan.');
        }
        $outstanding = $this->loanOutstanding($loan);
        if ((float) $data['amount'] > $outstanding + Money::EPSILON) {
            throw new FinanceException('Repayment is more than the outstanding loan ('.Money::format($outstanding).').');
        }
        $bank = MoneyAccount::findOrFail($data['money_account_id']);
        $this->money->assertLinked($bank);

        return app(JournalService::class)->createAndSubmit([
            'date' => $data['paid_at'],
            'memo' => 'Loan repayment: '.$loan->label,
            'reference' => $data['reference'] ?? null,
            'source_type' => 'loan_repayment',
            'source_id' => $loan->id,
        ], [
            ['account' => Accounts::id('loans_payable'), 'debit' => (float) $data['amount'], 'description' => 'Loan repayment'],
            ['account' => $bank->gl_account_id, 'credit' => (float) $data['amount'], 'money_account_id' => $bank->id],
        ]);
    }

    public function loanOutstanding(CapitalEntry $loan): float
    {
        $pending = JournalEntry::where('source_type', 'loan_repayment')->where('source_id', $loan->id)
            ->where('status', 'pending_approval')->sum('total');

        return Money::round((float) $loan->amount - (float) $loan->repayments()->sum('amount') - (float) $pending);
    }

    /**
     * Director credit grouped by owner and control number: how much each
     * director put in as a loan, how much has been repaid and what is left.
     *
     * @return \Illuminate\Support\Collection<int,array<string,mixed>>
     */
    public function creditByControlNumber()
    {
        return CapitalEntry::query()
            ->where(fn ($w) => $w->where('movement_type', 'loan')->orWhere('is_loan', true))
            ->whereIn('status', ['posted', 'legacy'])
            ->withSum('repayments', 'amount')
            ->get()
            ->groupBy(fn (CapitalEntry $e) => mb_strtolower(trim(($e->owner_name ?: $e->source).'|'.($e->control_number ?: ''))))
            ->map(function ($group) {
                $first = $group->first();
                $credit = Money::round($group->sum('amount'));
                $repaid = Money::round($group->sum('repayments_sum_amount'));

                return [
                    'director' => $first->owner_name ?: $first->source,
                    'control_number' => $first->control_number,
                    'credit' => $credit,
                    'repaid' => $repaid,
                    'outstanding' => Money::round($credit - $repaid),
                    'entries' => $group->count(),
                    'search' => $first->control_number ?: $first->owner_name,
                ];
            })
            ->sortByDesc('outstanding')->values();
    }
}
