<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\GlAccount;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\MoneyTransfer;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\Money;
use Illuminate\Support\Facades\DB;

/** Bank, cash, mobile-money and wallet accounts (blueprint p.06). */
class MoneyService
{
    public function __construct(private LedgerService $ledger, private ApprovalService $approvals)
    {
    }

    public function create(array $data): MoneyAccount
    {
        return DB::transaction(function () use ($data) {
            $root = GlAccount::findOrFail(Accounts::id('cash_root'));
            $gl = GlAccount::create([
                'code' => $this->nextCashCode($root),
                'name' => $data['name'],
                'type' => 'asset',
                'subtype' => 'cash',
                'parent_id' => $root->id,
                'is_postable' => true,
                'description' => 'Ledger account for money account '.$data['name'],
            ]);

            $account = MoneyAccount::create([
                'name' => $data['name'],
                'type' => $data['type'],
                'number' => $data['number'] ?? null,
                'provider' => $data['provider'] ?? null,
                'branch' => $data['branch'] ?? null,
                'currency' => $data['currency'] ?? config('finance.base_currency'),
                'opening_balance' => Money::round($data['opening_balance'] ?? 0),
                'opening_date' => $data['opening_date'] ?? today()->toDateString(),
                'notes' => $data['notes'] ?? null,
                'is_active' => true,
                'gl_account_id' => $gl->id,
                'created_by' => auth()->id(),
            ]);

            if ((float) $account->opening_balance > 0) {
                $je = $this->ledger->post([
                    'date' => $account->opening_date,
                    'memo' => 'Opening balance: '.$account->name,
                    'source_type' => 'opening',
                    'source_id' => $account->id,
                ], [
                    ['account' => $gl->id, 'debit' => (float) $account->opening_balance, 'money_account_id' => $account->id],
                    ['account' => Accounts::id('opening_equity'), 'credit' => (float) $account->opening_balance],
                ]);
                $account->update(['opening_journal_id' => $je->id]);
            }
            Audit::log('money_account.created', $account, 'Money account created: '.$account->name);

            return $account;
        });
    }

    /** Links an existing prod money account (created before the ledger) to a new ledger account. */
    public function linkLegacy(MoneyAccount $account): MoneyAccount
    {
        if ($account->gl_account_id) {
            return $account;
        }

        return DB::transaction(function () use ($account) {
            $root = GlAccount::findOrFail(Accounts::id('cash_root'));
            $gl = GlAccount::create([
                'code' => $this->nextCashCode($root), 'name' => $account->name, 'type' => 'asset', 'subtype' => 'cash',
                'parent_id' => $root->id, 'is_postable' => true, 'description' => 'Ledger account for money account '.$account->name,
            ]);
            $account->update(['gl_account_id' => $gl->id]);
            if ((float) $account->opening_balance > 0) {
                $je = $this->ledger->post([
                    'date' => $account->opening_date ?? today(), 'memo' => 'Opening balance: '.$account->name,
                    'source_type' => 'opening', 'source_id' => $account->id,
                ], [
                    ['account' => $gl->id, 'debit' => (float) $account->opening_balance, 'money_account_id' => $account->id],
                    ['account' => Accounts::id('opening_equity'), 'credit' => (float) $account->opening_balance],
                ]);
                $account->update(['opening_journal_id' => $je->id]);
            }
            Audit::log('money_account.linked', $account, 'Existing money account linked to the ledger: '.$account->name);

            return $account;
        });
    }

    public function update(MoneyAccount $account, array $data): MoneyAccount
    {
        $before = $account->only(['name', 'provider', 'branch', 'is_active']);
        $account->update(array_intersect_key($data, array_flip(['name', 'number', 'provider', 'branch', 'notes', 'is_active'])));
        $account->glAccount?->update(['name' => $account->name, 'is_active' => true]);
        Audit::log('money_account.updated', $account, 'Money account updated: '.$account->name, ['before' => $before]);

        return $account;
    }

    public function balance(MoneyAccount $account, ?string $asOf = null): float
    {
        return $account->gl_account_id ? $this->ledger->balance($account->gl_account_id, null, $asOf) : 0.0;
    }

    public function requestTransfer(array $data): MoneyTransfer
    {
        if ((int) $data['from_account_id'] === (int) $data['to_account_id']) {
            throw new FinanceException('Choose two different accounts.');
        }
        $from = MoneyAccount::findOrFail($data['from_account_id']);
        $this->assertLinked($from);
        $this->assertLinked(MoneyAccount::findOrFail($data['to_account_id']));
        if ($this->balance($from) + Money::EPSILON < (float) $data['amount']) {
            throw new FinanceException('Not enough money in '.$from->name.' (balance '.Money::format($this->balance($from)).').');
        }

        return DB::transaction(function () use ($data) {
            $t = MoneyTransfer::create([
                'from_account_id' => $data['from_account_id'],
                'to_account_id' => $data['to_account_id'],
                'amount' => Money::round($data['amount']),
                'transferred_at' => $data['transferred_at'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);
            $this->approvals->submit($t, (float) $t->amount);

            return $t->fresh();
        });
    }

    /** Approval handler. */
    public function transferApproved(MoneyTransfer $t, Approval $approval): void
    {
        $from = $t->from;
        if ($this->balance($from) + Money::EPSILON < (float) $t->amount) {
            throw new FinanceException('Not enough money in '.$from->name.' to complete this transfer.');
        }
        $je = $this->ledger->post([
            'date' => $t->transferred_at, 'memo' => 'Transfer '.$from->name.' to '.$t->to->name,
            'source_type' => 'transfer', 'source_id' => $t->id, 'reference' => $t->reference, 'approved_by' => $approval->decided_by,
        ], [
            ['account' => $t->to->gl_account_id, 'debit' => (float) $t->amount, 'money_account_id' => $t->to_account_id],
            ['account' => $from->gl_account_id, 'credit' => (float) $t->amount, 'money_account_id' => $t->from_account_id],
        ]);
        $t->update(['status' => 'posted', 'journal_entry_id' => $je->id, 'approved_by' => $approval->decided_by]);
    }

    public function assertLinked(MoneyAccount $account): void
    {
        if (! $account->gl_account_id) {
            throw new FinanceException($account->name.' is not linked to the ledger yet. Open Money Accounts and link it first.');
        }
        if (! $account->is_active) {
            throw new FinanceException($account->name.' is inactive.');
        }
    }

    private function nextCashCode(GlAccount $root): string
    {
        $base = (int) $root->code;
        $max = GlAccount::where('parent_id', $root->id)->pluck('code')->map(fn ($c) => (int) $c)->max() ?? $base;

        $next = max($max, $base) + 1;
        while (GlAccount::where('code', (string) $next)->exists()) {
            $next++;
        }

        return (string) $next;
    }
}
