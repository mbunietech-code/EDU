<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\FiscalPeriod;
use App\Finance\Models\GlAccount;
use App\Finance\Models\JournalEntry;
use App\Finance\Services\AttachmentService;
use App\Finance\Services\JournalService;
use App\Finance\Services\LedgerService;
use App\Finance\Services\PeriodService;
use App\Finance\Services\ReportService;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LedgerController extends Controller
{
    public function index(Request $request, ReportService $reports, LedgerService $ledger)
    {
        $tab = $request->input('tab', 'trial');
        $asOf = $request->date('as_of')?->toDateString() ?? today()->toDateString();
        $tb = $tab === 'trial' ? $reports->trialBalance(null, $asOf) : null;
        $accounts = $tab === 'chart' ? GlAccount::orderBy('code')->get() : null;
        $balances = $tab === 'chart' ? $ledger->movements(null, today()->toDateString()) : [];
        $journals = $tab === 'journals' ? JournalEntry::with('creator')
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('source'), fn ($q, $s) => $q->where('source_type', $s))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhere('memo', 'like', "%$s%")->orWhere('reference', 'like', "%$s%")))
            ->when($request->date('from'), fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
            ->when($request->date('to'), fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))
            ->latest('entry_date')->latest('id')->paginate(20)->withQueryString() : null;
        $year = (int) $request->input('year', FinanceSettings::fiscalYearOf(today()));
        $periods = $tab === 'periods' ? FiscalPeriod::with('closer')->where('fiscal_year', $year)->orderBy('starts_on')->get() : null;
        $rules = $tab === 'rules' ? GlAccount::whereNotNull('system_key')->get()->keyBy('system_key') : null;
        $posted = JournalEntry::where('status', 'posted')->count();
        $pending = JournalEntry::where('status', 'pending_approval')->count();
        $openPeriods = FiscalPeriod::where('status', 'open')->count();

        return view('finance.ledger.index', compact('tab', 'tb', 'asOf', 'accounts', 'balances', 'journals', 'periods', 'year', 'rules', 'posted', 'pending', 'openPeriods')
            + ['parents' => GlAccount::where('is_postable', false)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all()]);
    }

    public function account(Request $request, GlAccount $account, ReportService $reports)
    {
        [$from, $to] = $this->period($request, 'year');
        $gl = $reports->generalLedger($account->id, $from, $to);

        return view('finance.ledger.account', ['gl' => $gl, 'account' => $account, 'from' => $from, 'to' => $to,
            'parents' => GlAccount::where('is_postable', false)->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all()]);
    }

    public function journal(JournalEntry $journal)
    {
        $journal->load(['lines.account', 'lines.moneyAccount', 'lines.department', 'creator', 'approver', 'reversalOf', 'reversedBy', 'period']);

        return view('finance.ledger.journal', ['entry' => $journal, 'source' => $this->sourceUrl($journal)]);
    }

    public function createJournal()
    {
        return view('finance.ledger.journal-form', [
            'accounts' => GlAccount::postable()->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all(),
            'departments' => $this->departmentOptions(),
        ]);
    }

    public function storeJournal(Request $request, JournalService $journals, AttachmentService $files)
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'memo' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:120'],
            'lines' => ['required', 'array', 'min:2', 'max:40'],
            'lines.*.account' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.department_id' => ['nullable', 'integer', 'exists:finance_departments,id'],
            'support' => ['nullable', ...AttachmentService::RULE],
        ]);
        $lines = array_values(array_filter($data['lines'], fn ($l) => ! empty($l['account'])));
        $entry = $journals->createAndSubmit(['date' => $data['entry_date'], 'memo' => $data['memo'], 'reference' => $data['reference'] ?? null, 'source_type' => 'manual'], $lines);
        $files->store($entry, $request->file('support'));

        return $this->done("Journal {$entry->number} saved and sent for approval. It posts once approved.", route('fin.ledger.journals.show', $entry));
    }

    public function reverse(Request $request, JournalEntry $journal, LedgerService $ledger)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'date' => ['nullable', 'date']]);
        if (! in_array($journal->source_type, JournalEntry::REVERSIBLE_SOURCES, true)) {
            return back()->with('error', 'This entry belongs to a '.strtolower($journal->sourceLabel()).'. Correct it from that document (void, credit note or a correcting journal) so its status stays right.');
        }
        $rev = $ledger->reverse($journal, $data['reason'], $data['date'] ?? null);

        return $this->done("Reversed by {$rev->number}.", route('fin.ledger.journals.show', $rev));
    }

    public function storeAccount(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:finance_gl_accounts,code'],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(GlAccount::TYPES))],
            'parent_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'subtype' => ['nullable', 'in:cost_of_sales,fixed_asset,tax,payroll,contra'],
            'is_postable' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $a = GlAccount::create($data + ['is_postable' => $request->boolean('is_postable', true), 'is_active' => true]);
        Audit::log('account.created', $a, 'Ledger account created: '.$a->label());

        return $this->done('Account '.$a->label().' created.');
    }

    public function updateAccount(Request $request, GlAccount $account)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id', Rule::notIn([$account->id])],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $active = $request->boolean('is_active');
        if (! $active && $account->system_key) {
            return back()->with('error', 'This account is used by posting rules and cannot be deactivated.');
        }
        $before = $account->only(['name', 'is_active']);
        $account->update($data + ['is_active' => $active]);
        Audit::log('account.updated', $account, 'Ledger account updated: '.$account->label(), ['before' => $before]);

        return $this->done('Account updated.');
    }

    public function openYear(Request $request, LedgerService $ledger)
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2020', 'max:2100']]);
        $ledger->ensureFiscalYear($data['year']);
        Audit::log('period.year_opened', null, 'Fiscal year '.$data['year'].' periods created');

        return $this->done('Fiscal year '.$data['year'].' periods are ready.', route('fin.ledger.index', ['tab' => 'periods', 'year' => $data['year']]));
    }

    public function closePeriod(Request $request, FiscalPeriod $period, PeriodService $periods)
    {
        $periods->close($period, $request->input('note'));

        return $this->done("Period {$period->name} closed. No more postings can be dated in it.");
    }

    public function reopenPeriod(Request $request, FiscalPeriod $period, PeriodService $periods)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $periods->reopen($period, $data['reason']);

        return $this->done("Period {$period->name} reopened. This is logged as a control exception.");
    }

    public function yearEnd(Request $request, PeriodService $periods)
    {
        $data = $request->validate(['year' => ['required', 'integer']]);
        $je = $periods->closeYear($data['year']);

        return $this->done("Year-end close posted ({$je->number}). Profit/loss moved to retained earnings.", route('fin.ledger.journals.show', $je));
    }

    private function sourceUrl(JournalEntry $e): ?string
    {
        if (! $e->source_id) {
            return null;
        }

        return match ($e->source_type) {
            'invoice' => route('fin.sales.invoices.show', $e->source_id),
            'bill' => route('fin.payables.bills.show', $e->source_id),
            'expense', 'expense_payment' => route('fin.expenses.show', $e->source_id),
            'capital', 'loan_repayment' => route('fin.capital.show', $e->source_id),
            'payroll', 'payroll_payment' => route('fin.payroll.show', $e->source_id),
            'tax_payment' => route('fin.tax.show', $e->source_id),
            'opening' => route('fin.money.show', $e->source_id),
            'reversal' => route('fin.ledger.journals.show', $e->source_id),
            default => null,
        };
    }
}
