<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\BankStatement;
use App\Finance\Models\Bill;
use App\Finance\Models\Customer;
use App\Finance\Models\Expense;
use App\Finance\Models\Invoice;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\StatutoryReturn;
use App\Finance\Models\Supplier;
use App\Finance\Models\TaxObligation;
use App\Finance\Support\Money;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Dashboard numbers, navbar alerts and global search. */
class InsightService
{
    public function __construct(private BudgetService $budgets, private ReportService $reports)
    {
    }

    public function kpis(string $from, string $to): array
    {
        $pnl = $this->reports->profitAndLoss($from, $to);
        $ar = (float) Invoice::whereIn('status', Invoice::OPEN_STATUSES)->sum(DB::raw('total - amount_paid - credited'));
        $ap = (float) Bill::whereIn('status', Bill::OPEN_STATUSES)->sum(DB::raw('total - amount_paid'));
        $overdueAr = Invoice::whereIn('status', Invoice::OPEN_STATUSES)->whereDate('due_date', '<', today())->get();

        return [
            'cash' => $this->budgets->cashTotal(),
            'receivables' => Money::round($ar),
            'payables' => Money::round($ap),
            'revenue' => $pnl['revenue'],
            'expenses' => Money::round($pnl['expenses'] + $pnl['cost_of_sales']),
            'net_profit' => $pnl['net_profit'],
            'net_margin' => $pnl['net_margin'],
            'overdue_ar_count' => $overdueAr->count(),
            'overdue_ar_amount' => Money::round($overdueAr->sum(fn ($i) => $i->balance())),
            'pending_approvals' => Approval::where('status', 'pending')->count(),
        ];
    }

    /** @return list<array{level:string, title:string, detail:string, url:string}> */
    public function alerts(User $user): array
    {
        $a = [];
        $pending = Approval::where('status', 'pending')->get();
        $mine = $pending->filter(fn ($p) => $user->financeCan($p->required_permission) && (int) $p->requested_by !== (int) $user->id);
        if ($mine->count()) {
            $a[] = ['level' => 'info', 'title' => $mine->count().' approval(s) waiting for you', 'detail' => 'Maker-checker queue', 'url' => route('fin.approvals.index')];
        }
        if ($over = $pending->filter->isOverdue()->count()) {
            $a[] = ['level' => 'warning', 'title' => $over.' approval(s) overdue', 'detail' => 'Waiting longer than the escalation window', 'url' => route('fin.approvals.index', ['tab' => 'exceptions'])];
        }
        $odInv = Invoice::whereIn('status', Invoice::OPEN_STATUSES)->whereDate('due_date', '<', today())->count();
        if ($odInv) {
            $a[] = ['level' => 'warning', 'title' => $odInv.' overdue invoice(s)', 'detail' => 'Customers past their due date', 'url' => route('fin.receivables.index', ['filter' => 'overdue'])];
        }
        $odBills = Bill::whereIn('status', Bill::OPEN_STATUSES)->whereDate('due_date', '<', today())->count();
        if ($odBills) {
            $a[] = ['level' => 'danger', 'title' => $odBills.' supplier bill(s) past due', 'detail' => 'Schedule payment to avoid penalties', 'url' => route('fin.payables.index', ['filter' => 'overdue'])];
        }
        $dueSoon = TaxObligation::whereNotIn('status', ['filed', 'paid'])->whereDate('due_date', '<=', today()->addDays(7))->count()
            + StatutoryReturn::where('status', '!=', 'paid')->whereDate('due_date', '<=', today()->addDays(7))->count();
        if ($dueSoon) {
            $a[] = ['level' => 'danger', 'title' => $dueSoon.' tax / statutory deadline(s) within 7 days', 'detail' => 'Tax & Compliance calendar', 'url' => route('fin.tax.index')];
        }
        if ($open = BankStatement::where('status', 'open')->count()) {
            $a[] = ['level' => 'info', 'title' => $open.' reconciliation(s) still open', 'detail' => 'Match and close statements', 'url' => route('fin.reconciliation.index')];
        }
        if ($claims = Expense::where('payment_mode', 'claim')->where('status', 'approved')->count()) {
            $a[] = ['level' => 'info', 'title' => $claims.' approved claim(s) to reimburse', 'detail' => 'Staff are waiting to be paid back', 'url' => route('fin.expenses.index', ['tab' => 'claims'])];
        }

        return $a;
    }

    /** @return array<string, list<array{label:string, meta:string, url:string}>> */
    public function search(string $term, User $user): array
    {
        $t = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';
        $out = [];
        if (! $user->financeCan('finance.view')) {
            return $out;
        }
        $out['Invoices'] = Invoice::with('customer')->where(fn ($q) => $q->where('number', 'like', $t)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $t)))
            ->latest('id')->take(6)->get()->map(fn ($i) => ['label' => $i->number.' · '.$i->customer?->name, 'meta' => fin_money($i->total).' · '.$i->displayStatus(), 'url' => route('fin.sales.invoices.show', $i)])->all();
        $out['Bills'] = Bill::with('supplier')->where(fn ($q) => $q->where('number', 'like', $t)->orWhere('supplier_invoice_number', 'like', $t)->orWhereHas('supplier', fn ($c) => $c->where('name', 'like', $t)))
            ->latest('id')->take(6)->get()->map(fn ($b) => ['label' => $b->number.' · '.$b->supplier?->name, 'meta' => fin_money($b->total).' · '.$b->status, 'url' => route('fin.payables.bills.show', $b)])->all();
        $out['Customers'] = Customer::where('name', 'like', $t)->orWhere('code', 'like', $t)->orWhere('email', 'like', $t)->take(6)->get()
            ->map(fn ($c) => ['label' => $c->name, 'meta' => $c->code, 'url' => route('fin.receivables.customers.show', $c)])->all();
        $out['Suppliers'] = Supplier::where('name', 'like', $t)->orWhere('code', 'like', $t)->take(6)->get()
            ->map(fn ($s) => ['label' => $s->name, 'meta' => $s->code, 'url' => route('fin.payables.suppliers.show', $s)])->all();
        $out['Journals'] = JournalEntry::where('number', 'like', $t)->orWhere('memo', 'like', $t)->orWhere('reference', 'like', $t)->latest('id')->take(6)->get()
            ->map(fn ($j) => ['label' => $j->number.' · '.$j->memo, 'meta' => fin_money($j->total).' · '.$j->status, 'url' => route('fin.ledger.journals.show', $j)])->all();
        $out['Expenses'] = Expense::where('label', 'like', $t)->orWhere('number', 'like', $t)->latest('id')->take(6)->get()
            ->map(fn ($e) => ['label' => ($e->number ?? '#'.$e->id).' · '.$e->label, 'meta' => fin_money($e->amount).' · '.$e->status, 'url' => route('fin.expenses.show', $e)])->all();

        return array_filter($out);
    }
}
