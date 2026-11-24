<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\JournalLine;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\MoneyTransfer;
use App\Finance\Services\LedgerService;
use App\Finance\Services\MoneyService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MoneyAccountController extends Controller
{
    public function index(Request $request, MoneyService $money, LedgerService $ledger)
    {
        $tab = $request->input('tab', 'accounts');
        $accounts = MoneyAccount::orderByDesc('is_active')->orderBy('name')->get();
        $balances = $accounts->mapWithKeys(fn ($a) => [$a->id => $money->balance($a)]);
        $total = $balances->sum();

        $glIds = $accounts->pluck('gl_account_id')->filter()->all();
        $monthIn = $monthOut = 0;
        if ($glIds) {
            $mov = JournalLine::whereIn('gl_account_id', $glIds)
                ->whereHas('entry', fn ($e) => $e->whereIn('status', ['posted', 'reversed'])->where('source_type', '!=', 'transfer')
                    ->whereBetween('entry_date', [today()->startOfMonth(), today()]))
                ->selectRaw('SUM(debit) d, SUM(credit) c')->first();
            $monthIn = (float) $mov->d;
            $monthOut = (float) $mov->c;
        }
        $pendingTransfers = MoneyTransfer::where('status', 'pending_approval')->count();
        $unlinked = $accounts->whereNull('gl_account_id')->count();

        $transactions = $tab === 'transactions' ? JournalLine::with(['entry', 'moneyAccount'])->whereIn('gl_account_id', $glIds ?: [0])
            ->whereHas('entry', fn ($e) => $e->whereIn('status', ['posted', 'reversed']))
            ->when($request->input('account'), fn ($q, $a) => $q->where('money_account_id', $a))
            ->latest('id')->paginate(20)->withQueryString() : null;
        $transfers = $tab === 'transfers' ? MoneyTransfer::with(['from', 'to', 'creator'])->latest('id')->paginate(15)->withQueryString() : null;

        // Balance history: month-end total across accounts for the last 6 months.
        $history = [];
        for ($i = 5; $i >= 0; $i--) {
            $end = today()->startOfMonth()->subMonthsNoOverflow($i)->endOfMonth();
            $history[$end->format('M y')] = round(array_sum(array_map(fn ($id) => $ledger->balance($id, null, $end->toDateString()), $glIds)), 2);
        }

        return view('finance.money.index', compact('tab', 'accounts', 'balances', 'total', 'monthIn', 'monthOut', 'pendingTransfers',
            'unlinked', 'transactions', 'transfers', 'history') + ['moneyOptions' => $this->moneyOptions()]);
    }

    public function store(Request $request, MoneyService $money)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(MoneyAccount::TYPES))],
            'number' => ['nullable', 'string', 'max:120'],
            'provider' => ['nullable', 'string', 'max:80'],
            'branch' => ['nullable', 'string', 'max:120'],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'opening_date' => ['nullable', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $account = $money->create($data);

        return $this->done('Money account created'.((float) $account->opening_balance > 0 ? ' and opening balance posted.' : '.'), route('fin.money.show', $account));
    }

    public function show(Request $request, MoneyAccount $account, MoneyService $money, LedgerService $ledger)
    {
        $balance = $money->balance($account);
        [$from, $to] = $this->period($request, 'quarter');
        $lines = $account->gl_account_id ? JournalLine::with('entry')->select('finance_journal_lines.*')
            ->join('finance_journal_entries as e', 'e.id', '=', 'finance_journal_lines.journal_entry_id')
            ->whereIn('e.status', ['posted', 'reversed'])->where('gl_account_id', $account->gl_account_id)
            ->whereBetween('e.entry_date', [$from, $to])
            ->when($request->input('direction') === 'in', fn ($q) => $q->where('debit', '>', 0))
            ->when($request->input('direction') === 'out', fn ($q) => $q->where('credit', '>', 0))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('e.memo', 'like', "%$s%")->orWhere('e.reference', 'like', "%$s%")->orWhere('e.number', 'like', "%$s%")))
            ->orderByDesc('e.entry_date')->orderByDesc('finance_journal_lines.id')->paginate(20)->withQueryString() : null;

        $history = [];
        if ($account->gl_account_id) {
            for ($i = 5; $i >= 0; $i--) {
                $end = today()->startOfMonth()->subMonthsNoOverflow($i)->endOfMonth();
                $history[$end->format('M y')] = $ledger->balance($account->gl_account_id, null, $end->toDateString());
            }
        }

        return view('finance.money.show', compact('account', 'balance', 'lines', 'history', 'from', 'to'));
    }

    public function update(Request $request, MoneyAccount $account, MoneyService $money)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'number' => ['nullable', 'string', 'max:120'],
            'provider' => ['nullable', 'string', 'max:80'],
            'branch' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $money->update($account, $data);

        return $this->done('Money account updated.');
    }

    public function link(MoneyAccount $account, MoneyService $money)
    {
        $money->linkLegacy($account);

        return $this->done($account->name.' is now linked to the ledger.');
    }

    public function transfer(Request $request, MoneyService $money)
    {
        $data = $request->validate([
            'from_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'to_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id', 'different:from_account_id'],
            'amount' => ['required', 'numeric', 'min:1'],
            'transferred_at' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $money->requestTransfer($data);

        return $this->done('Transfer sent for approval. Balances change once it is approved.', route('fin.money.index', ['tab' => 'transfers']));
    }
}
