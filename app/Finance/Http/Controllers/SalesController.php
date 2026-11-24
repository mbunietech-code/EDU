<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\CreditNote;
use App\Finance\Models\Customer;
use App\Finance\Models\DocumentLine;
use App\Finance\Models\Invoice;
use App\Finance\Models\Quote;
use App\Finance\Models\TaxCode;
use App\Finance\Services\ReportService;
use App\Finance\Services\SalesService;
use App\Finance\Support\FinanceSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesController extends Controller
{
    public function index(Request $request, ReportService $reports, SalesService $sales)
    {
        $tab = $request->input('tab', 'invoices');
        $trend = $reports->monthlyTrend(6);
        $monthSales = (float) Invoice::whereNotIn('status', ['draft', 'void'])->whereBetween('issue_date', [today()->startOfMonth(), today()])->sum('total');
        $collected = (float) DB::table('finance_invoice_payments')->whereBetween('received_on', [today()->startOfMonth()->toDateString(), today()->toDateString()])->sum('amount');
        $drafts = Invoice::where('status', 'draft')->count();
        $collection = [
            'Paid' => Invoice::where('status', 'paid')->count(),
            'Partially paid' => Invoice::where('status', 'partially_paid')->count(),
            'Issued, unpaid' => Invoice::where('status', 'issued')->whereDate('due_date', '>=', today())->count(),
            'Overdue' => Invoice::whereIn('status', Invoice::OPEN_STATUSES)->whereDate('due_date', '<', today())->count(),
        ];
        $s = trim((string) $request->input('q'));
        $status = $request->input('status');

        $list = match ($tab) {
            'quotes' => Quote::with('customer')->when($status, fn ($q) => $q->where('status', $status))
                ->when($s, fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))))->latest('id')->paginate(15)->withQueryString(),
            'credit' => CreditNote::with(['invoice.customer'])->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(15)->withQueryString(),
            'products' => DB::table('products')->select('id', 'name', 'price', 'status', 'type')->orderBy('name')->paginate(20)->withQueryString(),
            'tax' => TaxCode::with('account')->orderBy('kind')->orderBy('code')->get(),
            default => Invoice::with('customer')
                ->when($status === 'overdue', fn ($q) => $q->whereIn('status', Invoice::OPEN_STATUSES)->whereDate('due_date', '<', today()), fn ($q) => $q->when($status, fn ($w) => $w->where('status', $status)))
                ->when($s, fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', "%$s%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$s%"))))
                ->when($request->date('from'), fn ($q, $d) => $q->whereDate('issue_date', '>=', $d))->when($request->date('to'), fn ($q, $d) => $q->whereDate('issue_date', '<=', $d))
                ->latest('id')->paginate(15)->withQueryString(),
        };
        $productSales = $tab === 'products' ? DocumentLine::where('document_type', 'invoice')->whereNotNull('product_id')
            ->whereIn('document_id', Invoice::whereNotIn('status', ['draft', 'void'])->select('id'))
            ->groupBy('product_id')->selectRaw('product_id, SUM(line_total) as revenue, COUNT(*) as line_count')->pluck('revenue', 'product_id') : collect();

        return view('finance.sales.index', compact('tab', 'trend', 'monthSales', 'collected', 'drafts', 'collection', 'list', 'productSales', 'status')
            + ['pendingImports' => $sales->pendingMainSitePayments(), 'pendingByMethod' => $sales->pendingByMethod(), 'moneyOptions' => $this->moneyOptions()]);
    }

    public function createInvoice(Request $request)
    {
        $inv = new Invoice(['issue_date' => today(), 'due_date' => today()->addDays(14), 'customer_id' => $request->input('customer')]);

        return view('finance.sales.invoice-form', ['invoice' => $inv, 'lines' => []] + $this->formOptions());
    }

    public function storeInvoice(Request $request, SalesService $sales)
    {
        [$data, $lines] = $this->docData($request, 'invoice');
        $inv = $sales->saveInvoice($data, $lines);
        if ($request->input('after') === 'issue') {
            $sales->issue($inv);

            return $this->done("Invoice {$inv->number} issued and posted to the ledger.", route('fin.sales.invoices.show', $inv));
        }

        return $this->done("Invoice {$inv->number} saved as draft.", route('fin.sales.invoices.show', $inv));
    }

    public function showInvoice(Invoice $invoice)
    {
        $invoice->load(['customer', 'lines.taxCode', 'lines.account', 'payments.moneyAccount', 'creditNotes', 'installments', 'reminders', 'journal.lines.account', 'creator']);

        return view('finance.sales.invoice', ['invoice' => $invoice, 'moneyOptions' => $this->moneyOptions()]);
    }

    public function editInvoice(Invoice $invoice)
    {
        abort_unless($invoice->status === 'draft', 403, 'Issued invoices cannot be edited. Use a credit note.');

        return view('finance.sales.invoice-form', ['invoice' => $invoice, 'lines' => $invoice->lines->toArray()] + $this->formOptions());
    }

    public function updateInvoice(Request $request, Invoice $invoice, SalesService $sales)
    {
        [$data, $lines] = $this->docData($request, 'invoice');
        $sales->saveInvoice($data, $lines, $invoice);
        if ($request->input('after') === 'issue') {
            $sales->issue($invoice->fresh('lines'));

            return $this->done("Invoice {$invoice->number} issued and posted.", route('fin.sales.invoices.show', $invoice));
        }

        return $this->done("Invoice {$invoice->number} updated.", route('fin.sales.invoices.show', $invoice));
    }

    public function issue(Invoice $invoice, SalesService $sales)
    {
        $sales->issue($invoice);

        return $this->done("Invoice {$invoice->number} issued and posted to the ledger.");
    }

    public function send(Invoice $invoice, SalesService $sales)
    {
        $sales->markSent($invoice);

        return $this->done("Invoice {$invoice->number} marked as sent. No email was sent from this local build: download the PDF and share it.");
    }

    public function void(Request $request, Invoice $invoice, SalesService $sales)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $sales->voidInvoice($invoice, $data['reason']);

        return $this->done("Invoice {$invoice->number} voided.");
    }

    public function payment(Request $request, Invoice $invoice, SalesService $sales)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'received_on' => ['required', 'date', 'before_or_equal:today'],
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'method' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:120'],
            'installment_id' => ['nullable', 'integer', 'exists:finance_installments,id'],
        ]);
        $p = $sales->recordPayment($invoice, $data);

        return $this->done("Payment {$p->number} of ".fin_money($p->amount).' recorded and posted.');
    }

    public function creditNote(Request $request, Invoice $invoice, SalesService $sales)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
            'issue_date' => ['required', 'date'],
        ]);
        $cn = $sales->requestCreditNote($invoice, $data);

        return $this->done("Credit note {$cn->number} sent for approval.");
    }

    public function pdf(Invoice $invoice)
    {
        abort_if($invoice->status === 'draft', 403, 'Issue the invoice before downloading it.');
        $invoice->load(['customer', 'lines.taxCode', 'payments']);
        $company = FinanceSettings::all();

        return Pdf::loadView('finance.sales.invoice-pdf', compact('invoice', 'company'))->download($invoice->number.'.pdf');
    }

    public function createQuote()
    {
        return view('finance.sales.quote-form', ['quote' => new Quote(['quote_date' => today(), 'valid_until' => today()->addDays(30)]), 'lines' => []] + $this->formOptions());
    }

    public function storeQuote(Request $request, SalesService $sales)
    {
        [$data, $lines] = $this->docData($request, 'quote');
        $q = $sales->saveQuote($data, $lines);

        return $this->done("Quote {$q->number} saved.", route('fin.sales.quotes.show', $q));
    }

    public function showQuote(Quote $quote)
    {
        return view('finance.sales.quote', ['quote' => $quote->load(['customer', 'lines.taxCode', 'invoice', 'creator'])]);
    }

    public function editQuote(Quote $quote)
    {
        abort_unless(in_array($quote->status, ['draft', 'sent'], true), 403, 'This quote can no longer be edited.');

        return view('finance.sales.quote-form', ['quote' => $quote, 'lines' => $quote->lines->toArray()] + $this->formOptions());
    }

    public function updateQuote(Request $request, Quote $quote, SalesService $sales)
    {
        [$data, $lines] = $this->docData($request, 'quote');
        $sales->saveQuote($data, $lines, $quote);

        return $this->done("Quote {$quote->number} updated.", route('fin.sales.quotes.show', $quote));
    }

    public function quoteStatus(Request $request, Quote $quote, SalesService $sales)
    {
        $data = $request->validate(['status' => ['required', 'in:sent,accepted,declined']]);
        $sales->setQuoteStatus($quote, $data['status']);

        return $this->done("Quote {$quote->number} marked {$data['status']}.");
    }

    public function convert(Quote $quote, SalesService $sales)
    {
        $inv = $sales->convertQuote($quote);

        return $this->done("Draft invoice {$inv->number} created from {$quote->number}.", route('fin.sales.invoices.show', $inv));
    }

    public function importMainSite(Request $request, SalesService $sales)
    {
        $data = $request->validate([
            'money_account_id' => ['nullable', 'integer', 'exists:finance_money_accounts,id'],
            'methods' => ['nullable', 'array'],
            'methods.*' => ['nullable', 'integer', 'exists:finance_money_accounts,id'],
            'from' => ['nullable', 'date'],
        ]);
        $target = ! empty($data['money_account_id']) ? (int) $data['money_account_id'] : array_filter($data['methods'] ?? []);
        if (! $target) {
            return back()->with('error', 'Choose the money account for at least one payment method.');
        }
        $n = $sales->importMainSitePayments($target, $data['from'] ?? null);
        if (is_array($target)) {
            $sales->rememberMethodAccounts($target);   // later approvals of these methods post by themselves
        }
        $left = $sales->pendingMainSitePayments();

        return $this->done($n ? "{$n} approved main-site payment(s) imported as paid invoices.".($left ? " {$left} still waiting (no account chosen for their method)." : '') : 'Nothing new to import.');
    }

    private function formOptions(): array
    {
        return [
            'customers' => Customer::where('status', 'active')->orderBy('name')->pluck('name', 'id')->all(),
            'accounts' => $this->accountOptions(['revenue']),
            'taxCodes' => $this->taxCodes(),
            'products' => DB::table('products')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'price'])
                ->mapWithKeys(fn ($p) => [$p->id => ['name' => $p->name, 'price' => (float) $p->price]])->all(),
        ];
    }

    private function docData(Request $request, string $type): array
    {
        $rules = [
            'customer_id' => ['required', 'integer', 'exists:finance_customers,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.gl_account_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],
            'lines.*.tax_code_id' => ['nullable', 'integer', 'exists:finance_tax_codes,id'],
        ];
        $rules += $type === 'invoice'
            ? ['issue_date' => ['required', 'date'], 'due_date' => ['required', 'date', 'after_or_equal:issue_date']]
            : ['quote_date' => ['required', 'date'], 'valid_until' => ['nullable', 'date', 'after_or_equal:quote_date']];
        $data = $request->validate($rules);
        $lines = $data['lines'];
        unset($data['lines']);

        return [$data, $lines];
    }
}
