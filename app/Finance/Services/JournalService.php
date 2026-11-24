<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\CapitalEntry;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\LoanRepayment;
use Illuminate\Support\Facades\DB;

/** Manual journals: prepared by an accountant, approved by someone else, then posted. */
class JournalService
{
    public function __construct(private LedgerService $ledger, private ApprovalService $approvals)
    {
    }

    public function createAndSubmit(array $header, array $lines): JournalEntry
    {
        return DB::transaction(function () use ($header, $lines) {
            $entry = $this->ledger->post(array_merge(['manual' => true], $header), $lines, 'draft');
            $this->approvals->submit($entry, (float) $entry->total, 'Journal '.$entry->number.': '.$entry->memo);

            return $entry->fresh();
        });
    }

    /** Approval handler. */
    public function approved(JournalEntry $entry, Approval $approval): void
    {
        $entry->forceFill(['status' => 'pending_approval'])->save();
        $this->ledger->postPending($entry->fresh('lines'), (int) $approval->decided_by);

        if ($entry->source_type === 'loan_repayment') {
            $loan = CapitalEntry::find($entry->source_id);
            $credit = $entry->lines()->where('credit', '>', 0)->first();
            LoanRepayment::create([
                'finance_capital_entry_id' => $loan->id,
                'amount' => $entry->total,
                'paid_at' => $entry->entry_date,
                'method' => 'ledger',
                'reference' => $entry->reference,
                'money_account_id' => $credit?->money_account_id,
                'journal_entry_id' => $entry->id,
                'created_by' => $entry->created_by,
            ]);
        }
    }
}
