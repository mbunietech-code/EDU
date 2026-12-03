<?php

namespace App\Finance\Services;

use App\Finance\Models\CapitalEntry;
use App\Finance\Models\Expense;
use App\Finance\Models\ExpenseCategory;
use App\Finance\Models\MoneyAccount;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use Illuminate\Support\Facades\DB;

/**
 * Historical migration (blueprint p.23 rule 08): capital entries and expenses
 * recorded by the current prod Finance screens before the ledger existed
 * (status "legacy") are posted once, keeping their original ids.
 */
class LegacyImportService
{
    public function __construct(private LedgerService $ledger, private MoneyService $money)
    {
    }

    public function pending(): array
    {
        return [
            'capital' => CapitalEntry::where('status', 'legacy')->whereNull('journal_entry_id')->orderBy('id')->get(),
            'expenses' => Expense::where('status', 'legacy')->whereNull('journal_entry_id')->orderBy('id')->get(),
            'money_accounts' => MoneyAccount::whereNull('gl_account_id')->orderBy('id')->get(),
        ];
    }

    public function postCapital(CapitalEntry $c, int $moneyAccountId): void
    {
        if ($c->status !== 'legacy' || $c->journal_entry_id) {
            throw new FinanceException('This capital entry is already in the ledger.');
        }
        $bank = MoneyAccount::findOrFail($c->money_account_id ?: $moneyAccountId);
        $this->money->assertLinked($bank);
        DB::transaction(function () use ($c, $bank) {
            $je = $this->ledger->post([
                'date' => $c->received_at ?? $c->created_at, 'memo' => 'Historic capital: '.$c->label, 'source_type' => 'capital', 'source_id' => $c->id,
            ], [
                ['account' => $bank->gl_account_id, 'debit' => (float) $c->amount, 'money_account_id' => $bank->id],
                ['account' => Accounts::id($c->is_loan ? 'loans_payable' : 'owner_capital'), 'credit' => (float) $c->amount],
            ]);
            $c->update(['status' => 'posted', 'movement_type' => $c->is_loan ? 'loan' : 'contribution', 'money_account_id' => $bank->id,
                'journal_entry_id' => $je->id, 'approved_by' => auth()->id(), 'approved_at' => now()]);
            Audit::log('legacy.capital_posted', $c, 'Historic capital entry #'.$c->id.' posted to the ledger');
        });
    }

    public function postExpense(Expense $e, int $moneyAccountId, ?int $categoryId = null, ?int $glAccountId = null): void
    {
        if ($e->status !== 'legacy' || $e->journal_entry_id) {
            throw new FinanceException('This expense is already in the ledger.');
        }
        $bank = MoneyAccount::findOrFail($e->money_account_id ?: $moneyAccountId);
        $this->money->assertLinked($bank);
        $cat = $categoryId ? ExpenseCategory::find($categoryId) : ExpenseCategory::where('name', $e->category)->first();
        $gl = $glAccountId ?: ($cat?->gl_account_id ?: Accounts::id('general_expense'));
        DB::transaction(function () use ($e, $bank, $cat, $gl) {
            $je = $this->ledger->post([
                'date' => $e->spent_at, 'memo' => 'Historic expense: '.$e->label, 'source_type' => 'expense', 'source_id' => $e->id,
            ], [
                ['account' => $gl, 'debit' => (float) $e->amount, 'description' => $e->label],
                ['account' => $bank->gl_account_id, 'credit' => (float) $e->amount, 'money_account_id' => $bank->id],
            ]);
            $e->update(['status' => 'paid', 'payment_mode' => 'paid', 'money_account_id' => $bank->id, 'gl_account_id' => $gl,
                'expense_category_id' => $cat?->id, 'journal_entry_id' => $je->id, 'approved_by' => auth()->id(), 'approved_at' => now()]);
            Audit::log('legacy.expense_posted', $e, 'Historic expense #'.$e->id.' posted to the ledger');
        });
    }
}
