<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\CapitalEntry;
use App\Finance\Models\JournalLine;
use App\Finance\Services\AttachmentService;
use App\Finance\Services\CapitalService;
use App\Finance\Services\LedgerService;
use App\Finance\Services\ReportService;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceSettings;
use Illuminate\Http\Request;

class CapitalController extends Controller
{
    public function index(Request $request, LedgerService $ledger, ReportService $reports, CapitalService $capital)
    {
        $tab = $request->input('tab', 'all');
        $q = CapitalEntry::with(['moneyAccount', 'creator'])->latest('id');
        match ($tab) {
            'contributions' => $q->where(fn ($w) => $w->where('movement_type', 'contribution')->orWhere(fn ($l) => $l->whereNull('movement_type')->where('is_loan', false))),
            'withdrawals' => $q->where('movement_type', 'withdrawal'),
            'loans' => $q->where(fn ($w) => $w->where('movement_type', 'loan')->orWhere('is_loan', true)),
            default => null,
        };
        if ($s = trim((string) $request->input('q'))) {
            $q->where(fn ($w) => $w->where('label', 'like', "%$s%")->orWhere('owner_name', 'like', "%$s%")->orWhere('reference', 'like', "%$s%"));
        }
        if ($st = $request->input('status')) {
            $q->where('status', $st);
        }
        $entries = $q->paginate(15)->withQueryString();

        $ownerCapital = -$ledger->balance(Accounts::id('owner_capital'));
        $drawings = $ledger->balance(Accounts::id('drawings'));
        $loans = -$ledger->balance(Accounts::id('loans_payable'));
        $retained = -$ledger->balance(Accounts::id('retained_earnings'));
        [$fyStart] = FinanceSettings::fiscalYearRange(FinanceSettings::fiscalYearOf(today()));
        $currentEarnings = $reports->profitAndLoss($fyStart->toDateString(), today()->toDateString())['net_profit'];
        $thisMonth = (float) CapitalEntry::where('status', 'posted')->whereBetween('received_at', [today()->startOfMonth(), today()])->sum('amount');
        $pending = CapitalEntry::where('status', 'pending_approval')->count();
        $legacy = CapitalEntry::where('status', 'legacy')->count();

        $creditRows = $capital->creditByControlNumber();

        $ledgerLines = $tab === 'ledger' ? JournalLine::with(['entry', 'account'])
            ->whereIn('gl_account_id', [Accounts::id('owner_capital'), Accounts::id('drawings'), Accounts::id('loans_payable'), Accounts::id('retained_earnings')])
            ->whereHas('entry', fn ($e) => $e->whereIn('status', ['posted', 'reversed']))->latest('id')->paginate(20)->withQueryString() : null;

        return view('finance.capital.index', compact('tab', 'entries', 'ownerCapital', 'drawings', 'loans', 'retained', 'currentEarnings',
            'thisMonth', 'pending', 'legacy', 'ledgerLines', 'creditRows') + ['moneyOptions' => $this->moneyOptions()]);
    }

    public function store(Request $request, CapitalService $capital)
    {
        $data = $request->validate([
            'movement_type' => ['required', 'in:contribution,withdrawal,loan'],
            'label' => ['required', 'string', 'max:200'],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999'],
            'received_at' => ['required', 'date', 'before_or_equal:today'],
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'owner_name' => ['nullable', 'string', 'max:150'],
            'control_number' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'evidence' => ['nullable', ...AttachmentService::RULE],
        ]);
        $entry = $capital->create($data, $request->file('evidence'));

        return $this->done('Capital transaction recorded and sent for approval.', route('fin.capital.show', $entry));
    }

    public function update(Request $request, CapitalEntry $capital)
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:200'],
            'owner_name' => ['nullable', 'string', 'max:150'],
            'control_number' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $before = $capital->only(['label', 'owner_name', 'control_number', 'reference', 'notes']);
        $capital->update($data);
        Audit::log('capital.updated', $capital, 'Capital entry details updated',
            ['before' => $before, 'after' => $data]);

        return $this->done('Capital entry updated.', route('fin.capital.show', $capital));
    }

    public function show(CapitalEntry $capital, CapitalService $service)
    {
        $capital->load(['moneyAccount', 'creator', 'approver', 'journal.lines.account', 'repayments.moneyAccount']);
        $outstanding = ($capital->movement_type === 'loan' || $capital->is_loan) ? $service->loanOutstanding($capital) : null;

        return view('finance.capital.show', ['entry' => $capital, 'outstanding' => $outstanding, 'moneyOptions' => $this->moneyOptions()]);
    }

    public function repayment(Request $request, CapitalEntry $capital, CapitalService $service)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $je = $service->requestRepayment($capital, $data);

        return $this->done("Repayment journal {$je->number} sent for approval. It posts once approved.");
    }
}
