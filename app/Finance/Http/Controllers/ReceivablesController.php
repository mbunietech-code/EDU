<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Customer;
use App\Finance\Models\Installment;
use App\Finance\Models\Invoice;
use App\Finance\Models\InvoicePayment;
use App\Finance\Models\Reminder;
use App\Finance\Services\ReportService;
use App\Finance\Services\SalesService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReceivablesController extends Controller
{
    public function index(Request $request, ReportService $reports)
    {
        $tab = $request->input('tab', $request->input('filter') === 'overdue' ? 'overdue' : 'balances');
        $aging = $reports->arAging(today()->toDateString());
        $collected = (float) InvoicePayment::whereBetween('received_on', [today()->startOfMonth(), today()])->sum('amount');
        $overdue = Invoice::with('customer')->whereIn('status', Invoice::OPEN_STATUSES)->whereDate('due_date', '<', today())->orderBy('due_date')->get();
        $pipeline = [
            'Not yet due' => $aging['buckets']['current'],
            '1-30 days late' => $aging['buckets']['1-30'],
            '31-60 days late' => $aging['buckets']['31-60'],
            '61-90 days late' => $aging['buckets']['61-90'],
            '90+ days late' => $aging['buckets']['90+'],
        ];
        $s = trim((string) $request->input('q'));

        $data = match ($tab) {
            'customers' => Customer::with('user')->when($s, fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('code', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))
                ->withCount('invoices')->orderBy('name')->paginate(15)->withQueryString(),
            'partial' => Invoice::with('customer')->where('status', 'partially_paid')->orderBy('due_date')->paginate(15)->withQueryString(),
            'installments' => Installment::with('invoice.customer')->where('status', 'open')->orderBy('due_date')->paginate(20)->withQueryString(),
            'reminders' => Reminder::with(['invoice.customer'])->latest('id')->paginate(20)->withQueryString(),
            'aging' => null,
            'overdue' => null,
            default => Customer::query()->select('finance_customers.*')
                ->selectSub(Invoice::selectRaw('COALESCE(SUM(total - amount_paid - credited), 0)')->whereColumn('customer_id', 'finance_customers.id')->whereIn('status', Invoice::OPEN_STATUSES), 'open_balance')
                ->selectSub(Invoice::selectRaw('MIN(due_date)')->whereColumn('customer_id', 'finance_customers.id')->whereIn('status', Invoice::OPEN_STATUSES), 'oldest_due')
                ->when($s, fn ($q) => $q->where('name', 'like', "%$s%"))
                ->whereHas('invoices', fn ($i) => $i->whereIn('status', Invoice::OPEN_STATUSES))->orderByDesc('open_balance')->paginate(15)->withQueryString(),
        };

        return view('finance.receivables.index', compact('tab', 'aging', 'collected', 'overdue', 'pipeline', 'data'));
    }

    public function customer(Customer $customer)
    {
        $invoices = $customer->invoices()->latest('issue_date')->get();
        $payments = InvoicePayment::with('invoice')->whereIn('invoice_id', $invoices->pluck('id'))->latest('received_on')->get();
        $rows = collect();
        foreach ($invoices->whereNotIn('status', ['draft', 'void']) as $i) {
            $rows->push(['date' => $i->issue_date, 'doc' => $i->number, 'text' => 'Invoice', 'charge' => (float) $i->total, 'paid' => 0, 'url' => route('fin.sales.invoices.show', $i)]);
            foreach ($i->creditNotes()->where('status', 'approved')->get() as $c) {
                $rows->push(['date' => $c->issue_date, 'doc' => $c->number, 'text' => 'Credit note', 'charge' => 0, 'paid' => $c->total(), 'url' => route('fin.sales.invoices.show', $i)]);
            }
        }
        foreach ($payments as $p) {
            $rows->push(['date' => $p->received_on, 'doc' => $p->number, 'text' => 'Payment on '.$p->invoice->number, 'charge' => 0, 'paid' => (float) $p->amount, 'url' => route('fin.sales.invoices.show', $p->invoice)]);
        }
        $running = 0;
        $statement = $rows->sortBy(fn ($r) => $r['date']->format('Ymd'))->values()->map(function ($r) use (&$running) {
            $running += $r['charge'] - $r['paid'];

            return $r + ['balance' => round($running, 2)];
        });

        return view('finance.receivables.customer', compact('customer', 'invoices', 'statement'));
    }

    public function storeCustomer(Request $request, SalesService $sales)
    {
        $c = $sales->saveCustomer($this->customerData($request));

        return $this->done('Customer saved.', route('fin.receivables.customers.show', $c));
    }

    public function updateCustomer(Request $request, Customer $customer, SalesService $sales)
    {
        $sales->saveCustomer($this->customerData($request), $customer);

        return $this->done('Customer updated.');
    }

    public function installments(Request $request, Invoice $invoice, SalesService $sales)
    {
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:2', 'max:24'],
            'first_due' => ['required', 'date'],
            'every' => ['nullable', 'in:month,week'],
        ]);
        $sales->createInstallments($invoice, $data['count'], $data['first_due'], $data['every'] ?? 'month');

        return $this->done('Instalment plan saved.');
    }

    public function reminder(Request $request, Invoice $invoice, SalesService $sales)
    {
        $data = $request->validate(['channel' => ['required', 'in:email,sms,phone,letter'], 'message' => ['nullable', 'string', 'max:1000']]);
        $sales->logReminder($invoice, $data['channel'], $data['message'] ?? null);

        return $this->done('Reminder logged. Nothing was sent: contact the customer through your usual channel.');
    }

    private function customerData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'in:individual,organisation'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tin' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'in:active,inactive'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'member_email' => ['nullable', 'email'],
        ]);
        if (! empty($data['member_email'])) {
            $data['user_id'] = User::where('email', $data['member_email'])->value('id');
            if (! $data['user_id']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['member_email' => 'No main-site member has that email.']);
            }
        }
        unset($data['member_email']);
        $data['status'] ??= 'active';

        return $data;
    }
}
