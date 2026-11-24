<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\BankStatement;
use App\Finance\Models\BankStatementLine;
use App\Finance\Models\GlAccount;
use App\Finance\Models\JournalLine;
use App\Finance\Models\MoneyAccount;
use App\Finance\Services\ReconciliationService;
use Illuminate\Http\Request;

class ReconciliationController extends Controller
{
    public function index(Request $request)
    {
        $statements = BankStatement::with(['moneyAccount', 'closer'])->withCount([
            'lines', 'lines as open_count' => fn ($q) => $q->whereIn('status', ['unmatched', 'investigating']),
        ])->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('account'), fn ($q, $a) => $q->where('money_account_id', $a))
            ->latest('period_end')->paginate(15)->withQueryString();
        $open = BankStatement::where('status', 'open')->count();
        $unmatched = BankStatementLine::whereIn('status', ['unmatched', 'investigating'])->whereHas('statement', fn ($q) => $q->where('status', 'open'))->count();
        $lastClosed = BankStatement::where('status', 'closed')->latest('period_end')->first();

        return view('finance.reconciliation.index', compact('statements', 'open', 'unmatched', 'lastClosed') + [
            'moneyOptions' => $this->moneyOptions(), 'accounts' => MoneyAccount::orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    public function import(Request $request, ReconciliationService $svc)
    {
        $data = $request->validate([
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'opening_balance' => ['required', 'numeric'],
            'closing_balance' => ['required', 'numeric'],
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
        ]);
        $st = $svc->import(MoneyAccount::findOrFail($data['money_account_id']), $request->file('file'), $data);
        $matched = $svc->autoMatch($st);

        return $this->done($st->lines()->count()." lines imported, {$matched} matched automatically.", route('fin.reconciliation.show', $st));
    }

    public function template()
    {
        return $this->csv('statement-template.csv', [
            ['date', 'description', 'reference', 'amount'],
            [today()->toDateString(), 'Customer payment M-Pesa', 'QX12ABC', '150000'],
            [today()->toDateString(), 'Bank charges', '', '-2500'],
        ]);
    }

    public function show(Request $request, BankStatement $statement, ReconciliationService $svc)
    {
        $statement->load(['moneyAccount', 'lines.journalLine.entry', 'closer']);
        $summary = $svc->summary($statement);
        $filter = $request->input('show', 'open');
        $lines = $statement->lines->when($filter === 'open', fn ($c) => $c->whereIn('status', ['unmatched', 'investigating']))
            ->when($filter === 'matched', fn ($c) => $c->where('status', 'matched'))->when($filter === 'excluded', fn ($c) => $c->where('status', 'excluded'));
        $candidates = $summary['unmatched_book'];
        $counterAccounts = GlAccount::postable()->whereIn('type', ['expense', 'revenue'])->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all();

        return view('finance.reconciliation.show', compact('statement', 'summary', 'lines', 'filter', 'candidates', 'counterAccounts'));
    }

    public function auto(BankStatement $statement, ReconciliationService $svc)
    {
        $n = $svc->autoMatch($statement);

        return $this->done("{$n} line(s) matched automatically.");
    }

    public function match(Request $request, BankStatementLine $line, ReconciliationService $svc)
    {
        $data = $request->validate(['journal_line_id' => ['required', 'integer', 'exists:finance_journal_lines,id']]);
        $svc->match($line, (int) $data['journal_line_id']);

        return $this->done('Matched.');
    }

    public function status(Request $request, BankStatementLine $line, ReconciliationService $svc)
    {
        $data = $request->validate(['status' => ['required', 'in:unmatched,investigating,excluded'], 'note' => ['nullable', 'string', 'max:500']]);
        $svc->setStatus($line, $data['status'], $data['note'] ?? null);

        return $this->done('Line marked '.$data['status'].'.');
    }

    public function adjust(Request $request, BankStatementLine $line, ReconciliationService $svc)
    {
        $data = $request->validate(['counter_account_id' => ['required', 'integer', 'exists:finance_gl_accounts,id']]);
        $svc->postAdjustment($line, (int) $data['counter_account_id']);

        return $this->done('Adjustment posted and matched.');
    }

    public function close(Request $request, BankStatement $statement, ReconciliationService $svc)
    {
        $svc->close($statement, $request->input('note'));

        return $this->done('Reconciliation closed.');
    }
}
