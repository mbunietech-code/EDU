<?php

namespace App\Finance\Services;

use App\Finance\Models\Approval;
use App\Finance\Models\CreditNote;
use App\Finance\Models\Customer;
use App\Finance\Models\DocumentLine;
use App\Finance\Models\Installment;
use App\Finance\Models\Invoice;
use App\Finance\Models\InvoicePayment;
use App\Finance\Models\JournalEntry;
use App\Finance\Models\MoneyAccount;
use App\Finance\Models\Quote;
use App\Finance\Models\Reminder;
use App\Finance\Models\TaxCode;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use App\Finance\Support\FinanceSettings;
use App\Finance\Support\Money;
use App\Finance\Support\Numbering;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Sales & invoicing and debtors (blueprint p.09–10). */
class SalesService
{
    public function __construct(private LedgerService $ledger, private ApprovalService $approvals, private MoneyService $money)
    {
    }

    public function saveCustomer(array $data, ?Customer $c = null): Customer
    {
        $isNew = ! $c;
        $c ??= new Customer(['code' => $this->nextCode(), 'created_by' => auth()->id()]);
        $c->fill(array_intersect_key($data, array_flip(['user_id', 'name', 'type', 'email', 'phone', 'tin', 'address', 'payment_terms_days', 'credit_limit', 'status', 'notes'])))->save();
        Audit::log($isNew ? 'customer.created' : 'customer.updated', $c, 'Customer '.($isNew ? 'created' : 'updated').': '.$c->name);

        return $c;
    }

    public function saveQuote(array $data, array $lines, ?Quote $q = null): Quote
    {
        if ($q && ! in_array($q->status, ['draft', 'sent'], true)) {
            throw new FinanceException('Only draft or sent quotes can be edited.');
        }
        $calc = DocumentMath::compute($lines);

        return DB::transaction(function () use ($data, $calc, $q) {
            $q ??= new Quote(['number' => Numbering::next('QUO'), 'created_by' => auth()->id(), 'status' => 'draft']);
            $q->fill([
                'customer_id' => $data['customer_id'], 'quote_date' => $data['quote_date'], 'valid_until' => $data['valid_until'] ?? null,
                'notes' => $data['notes'] ?? null, 'subtotal' => $calc['subtotal'], 'tax_total' => $calc['tax'],
                'total' => Money::round($calc['subtotal'] + $calc['tax']),
            ])->save();
            $this->saveLines('quote', $q->id, $calc['lines']);
            Audit::log('quote.saved', $q, "Quote {$q->number} saved · ".Money::format($q->total));

            return $q;
        });
    }

    public function setQuoteStatus(Quote $q, string $status): void
    {
        $allowed = ['sent' => ['draft'], 'accepted' => ['draft', 'sent'], 'declined' => ['draft', 'sent']];
        if (! in_array($q->status, $allowed[$status] ?? [], true)) {
            throw new FinanceException("A {$q->status} quote cannot be marked {$status}.");
        }
        $q->update(['status' => $status]);
        Audit::log('quote.'.$status, $q, "Quote {$q->number} marked {$status}");
    }

    public function convertQuote(Quote $q): Invoice
    {
        if (! in_array($q->status, ['accepted', 'sent', 'draft'], true) || $q->invoice_id) {
            throw new FinanceException('This quote has already been converted or is closed.');
        }
        $lines = $q->lines->map(fn ($l) => $l->only(['product_id', 'description', 'gl_account_id', 'quantity', 'unit_price', 'tax_code_id']))->all();
        $customer = $q->customer;
        $invoice = $this->saveInvoice([
            'customer_id' => $q->customer_id, 'quote_id' => $q->id, 'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays($customer->payment_terms_days ?? 14)->toDateString(), 'notes' => $q->notes,
        ], $lines);
        $q->update(['status' => 'converted', 'invoice_id' => $invoice->id]);

        return $invoice;
    }

    public function saveInvoice(array $data, array $lines, ?Invoice $inv = null): Invoice
    {
        if ($inv && $inv->status !== 'draft') {
            throw new FinanceException('Issued invoices cannot be edited. Use a credit note to correct them.');
        }
        $calc = DocumentMath::compute($lines);

        return DB::transaction(function () use ($data, $calc, $inv) {
            $inv ??= new Invoice(['number' => Numbering::next('INV'), 'created_by' => auth()->id(), 'status' => 'draft']);
            $inv->fill([
                'customer_id' => $data['customer_id'], 'quote_id' => $data['quote_id'] ?? $inv->quote_id,
                'order_id' => $data['order_id'] ?? $inv->order_id, 'issue_date' => $data['issue_date'], 'due_date' => $data['due_date'],
                'notes' => $data['notes'] ?? null, 'subtotal' => $calc['subtotal'], 'tax_total' => $calc['tax'],
                'total' => Money::round($calc['subtotal'] + $calc['tax']),
            ])->save();
            $this->saveLines('invoice', $inv->id, $calc['lines']);
            Audit::log('invoice.saved', $inv, "Invoice {$inv->number} saved · ".Money::format($inv->total));

            return $inv;
        });
    }

    /** Issue: Dr AR, Cr revenue lines, Cr VAT output. */
    public function issue(Invoice $inv): void
    {
        if ($inv->status !== 'draft') {
            throw new FinanceException('Only draft invoices can be issued.');
        }
        DB::transaction(function () use ($inv) {
            $lines = [['account' => Accounts::id('ar'), 'debit' => (float) $inv->total, 'description' => 'Invoice '.$inv->number,
                'party_type' => 'customer', 'party_id' => $inv->customer_id]];
            foreach ($inv->lines as $l) {
                $lines[] = ['account' => $l->gl_account_id ?: Accounts::id('sales_revenue'), 'credit' => (float) $l->line_total,
                    'description' => $l->description, 'party_type' => 'customer', 'party_id' => $inv->customer_id];
                if ((float) $l->tax_amount > 0) {
                    $code = $l->tax_code_id ? TaxCode::find($l->tax_code_id) : null;
                    $lines[] = ['account' => $code?->gl_account_id ?: Accounts::id('vat_output'), 'credit' => (float) $l->tax_amount, 'description' => 'VAT output: '.$l->description];
                }
            }
            $je = $this->ledger->post([
                'date' => $inv->issue_date, 'memo' => 'Invoice '.$inv->number.' · '.$inv->customer->name,
                'source_type' => 'invoice', 'source_id' => $inv->id,
            ], $lines);
            $inv->update(['status' => 'issued', 'issued_by' => auth()->id(), 'journal_entry_id' => $je->id]);
        });
    }

    /** Marks as sent. No email is sent from the local build; the action is logged honestly. */
    public function markSent(Invoice $inv): void
    {
        if (! in_array($inv->status, Invoice::OPEN_STATUSES, true)) {
            throw new FinanceException('Issue the invoice before marking it as sent.');
        }
        $inv->update(['sent_at' => now()]);
        Audit::log('invoice.marked_sent', $inv, "Invoice {$inv->number} marked as sent (no email sent from the local build)");
    }

    public function voidInvoice(Invoice $inv, string $reason): void
    {
        if ((float) $inv->amount_paid > 0 || (float) $inv->credited > 0) {
            throw new FinanceException('An invoice with payments or credit notes cannot be voided. Issue a credit note instead.');
        }
        DB::transaction(function () use ($inv, $reason) {
            if ($inv->journal && $inv->journal->isPosted()) {
                $this->ledger->reverse($inv->journal, 'Invoice voided: '.$reason);
            }
            $inv->update(['status' => 'void', 'notes' => trim(($inv->notes ?? '')."\nVoided: ".$reason)]);
            Audit::log('invoice.voided', $inv, "Invoice {$inv->number} voided: {$reason}");
        });
    }

    /** Collection: Dr money account, Cr AR. */
    public function recordPayment(Invoice $inv, array $data): InvoicePayment
    {
        if (! in_array($inv->status, Invoice::OPEN_STATUSES, true)) {
            throw new FinanceException('Payments can only be recorded on issued, unpaid invoices.');
        }
        $amount = Money::round($data['amount']);
        if ($amount <= 0 || $amount > $inv->balance() + Money::EPSILON) {
            throw new FinanceException('Amount must be above zero and not more than the balance of '.Money::format($inv->balance()).'.');
        }
        $bank = MoneyAccount::findOrFail($data['money_account_id']);
        $this->money->assertLinked($bank);

        return DB::transaction(function () use ($inv, $data, $amount, $bank) {
            $p = InvoicePayment::create([
                'number' => Numbering::next('RCT'), 'invoice_id' => $inv->id, 'money_account_id' => $bank->id, 'amount' => $amount,
                'received_on' => $data['received_on'], 'method' => $data['method'] ?? null, 'reference' => $data['reference'] ?? null,
                'installment_id' => $data['installment_id'] ?? null, 'created_by' => auth()->id(),
            ]);
            $je = $this->ledger->post([
                'date' => $p->received_on, 'memo' => 'Collection on '.$inv->number.' · '.$inv->customer->name,
                'source_type' => 'invoice_payment', 'source_id' => $p->id, 'reference' => $p->reference,
            ], [
                ['account' => $bank->gl_account_id, 'debit' => $amount, 'money_account_id' => $bank->id],
                ['account' => Accounts::id('ar'), 'credit' => $amount, 'party_type' => 'customer', 'party_id' => $inv->customer_id],
            ]);
            $p->update(['journal_entry_id' => $je->id]);
            $inv->increment('amount_paid', $amount);
            $this->allocateToInstallments($inv, $amount, $p->installment_id);
            $this->refreshStatus($inv);

            return $p;
        });
    }

    public function requestCreditNote(Invoice $inv, array $data): CreditNote
    {
        if (! in_array($inv->status, ['issued', 'partially_paid', 'paid'], true)) {
            throw new FinanceException('Credit notes can only be issued against issued invoices.');
        }
        $net = Money::round($data['amount']);
        $ratio = (float) $inv->subtotal > 0 ? (float) $inv->tax_total / (float) $inv->subtotal : 0;
        $tax = Money::round($net * $ratio);
        $pendingCredits = (float) $inv->creditNotes()->where('status', 'pending_approval')->get()->sum(fn ($c) => $c->total());
        $creditable = (float) $inv->total - (float) $inv->credited - $pendingCredits;
        if ($net <= 0 || $net + $tax > $creditable + Money::EPSILON) {
            throw new FinanceException('The credit note cannot be more than what is left on the invoice ('.Money::format($creditable).' incl. tax).');
        }

        return DB::transaction(function () use ($inv, $data, $net, $tax) {
            $cn = CreditNote::create([
                'number' => Numbering::next('CN'), 'invoice_id' => $inv->id, 'issue_date' => $data['issue_date'] ?? today(),
                'amount' => $net, 'tax_amount' => $tax, 'reason' => $data['reason'], 'status' => 'draft', 'created_by' => auth()->id(),
            ]);
            $this->approvals->submit($cn, $cn->total());

            return $cn->fresh();
        });
    }

    /** Approval handler: Dr sales returns + VAT output, Cr AR. */
    public function creditNoteApproved(CreditNote $cn, Approval $a): void
    {
        $inv = $cn->invoice;
        $total = $cn->total();
        $je = $this->ledger->post([
            'date' => $cn->issue_date, 'memo' => 'Credit note '.$cn->number.' on '.$inv->number, 'source_type' => 'credit_note',
            'source_id' => $cn->id, 'approved_by' => $a->decided_by,
        ], [
            ['account' => Accounts::id('sales_returns'), 'debit' => (float) $cn->amount, 'description' => $cn->reason],
            ['account' => Accounts::id('vat_output'), 'debit' => (float) $cn->tax_amount, 'description' => 'VAT on credit note'],
            ['account' => Accounts::id('ar'), 'credit' => $total, 'party_type' => 'customer', 'party_id' => $inv->customer_id],
        ]);
        $cn->update(['status' => 'approved', 'approved_by' => $a->decided_by, 'approved_at' => now(), 'journal_entry_id' => $je->id]);
        $inv->increment('credited', $total);
        $this->refreshStatus($inv);
    }

    /** Splits the open balance into equal instalments. */
    public function createInstallments(Invoice $inv, int $count, string $firstDue, string $every = 'month'): void
    {
        if (! in_array($inv->status, Invoice::OPEN_STATUSES, true)) {
            throw new FinanceException('Instalment plans are only for open invoices.');
        }
        if ($count < 2 || $count > 24) {
            throw new FinanceException('Choose between 2 and 24 instalments.');
        }
        DB::transaction(function () use ($inv, $count, $firstDue, $every) {
            $inv->installments()->where('status', 'open')->where('amount_paid', 0)->delete();
            $balance = $inv->balance();
            $each = floor($balance / $count * 100) / 100;
            $date = Carbon::parse($firstDue);
            $seq = (int) $inv->installments()->max('sequence');
            for ($i = 1; $i <= $count; $i++) {
                $amount = $i === $count ? Money::round($balance - $each * ($count - 1)) : $each;
                Installment::create(['invoice_id' => $inv->id, 'sequence' => $seq + $i, 'due_date' => $date->toDateString(), 'amount' => $amount]);
                $date = $every === 'week' ? $date->addWeek() : $date->addMonthNoOverflow();
            }
            Audit::log('invoice.installments', $inv, "Instalment plan of {$count} created on {$inv->number}");
        });
    }

    public function logReminder(Invoice $inv, string $channel, ?string $message = null): Reminder
    {
        if (! in_array($inv->status, Invoice::OPEN_STATUSES, true)) {
            throw new FinanceException('Reminders are only for unpaid invoices.');
        }
        $message ??= "Dear {$inv->customer->name}, invoice {$inv->number} of ".Money::format($inv->balance())
            .' was due on '.$inv->due_date->format('d M Y').'. Kindly arrange payment. MbunieHub Finance.';
        $r = Reminder::create(['invoice_id' => $inv->id, 'channel' => $channel, 'message' => $message, 'status' => 'logged', 'created_by' => auth()->id()]);
        Audit::log('invoice.reminder', $inv, "Reminder logged for {$inv->number} via {$channel} (not sent: no live email/SMS in local build)");

        return $r;
    }

    /**
     * Brings approved main-site payments (prod `payments` table) into the
     * ledger as paid invoices. Idempotent: each payment is imported once.
     *
     * @return int number imported
     */
    public function importMainSitePayments(int|array $target, ?string $from = null, ?int $onlyPaymentId = null): int
    {
        // One money account for every payment, or a map payment_method => money account id.
        // With a map, only those methods are imported; the rest stay pending for later.
        $single = is_int($target) ? MoneyAccount::findOrFail($target) : null;
        $banks = [];
        foreach (is_array($target) ? array_filter($target) : [] as $method => $id) {
            $banks[(string) $method] = MoneyAccount::findOrFail((int) $id);
        }
        foreach ($single ? [$single] : $banks as $b) {
            $this->money->assertLinked($b);
        }
        if (! $single && ! $banks) {
            return 0;
        }
        $done = JournalEntry::where('source_type', 'main_payment')->pluck('source_id')->all();

        $q = DB::table('payments')->where('status', 'approved')->whereNotIn('id', $done ?: [0]);
        if ($banks) {
            $q->whereIn('payment_method', array_keys($banks));
        }
        if ($from) {
            $q->whereDate(DB::raw('COALESCE(reviewed_at, created_at)'), '>=', $from);
        }
        if ($onlyPaymentId) {
            $q->where('id', $onlyPaymentId);
        }
        $count = 0;
        foreach ($q->orderBy('id')->get() as $pay) {
            $bank = $single ?? $banks[$pay->payment_method];
            DB::transaction(function () use ($pay, $bank, &$count) {
                $order = $pay->order_id ? DB::table('orders')->where('id', $pay->order_id)->first() : null;
                $user = $pay->user_id ? User::find($pay->user_id) : null;
                $customer = $user
                    ? Customer::firstOrCreate(['user_id' => $user->id], ['code' => $this->nextCode(), 'name' => $user->name, 'email' => $user->email, 'created_by' => auth()->id()])
                    : Customer::firstOrCreate(['code' => 'CUS-WALKIN'], ['name' => 'Walk-in customer', 'created_by' => auth()->id()]);
                $product = $order && $order->product_id ? DB::table('products')->where('id', $order->product_id)->first() : null;
                $date = Carbon::parse($pay->reviewed_at ?? $pay->created_at)->toDateString();
                $amount = Money::round($pay->amount);

                $inv = Invoice::create([
                    'number' => Numbering::next('INV', (int) substr($date, 0, 4)), 'customer_id' => $customer->id, 'order_id' => $pay->order_id,
                    'issue_date' => $date, 'due_date' => $date, 'subtotal' => $amount, 'tax_total' => 0, 'total' => $amount,
                    'amount_paid' => $amount, 'status' => 'paid', 'created_by' => auth()->id(), 'issued_by' => auth()->id(),
                    'notes' => 'Imported from main-site payment #'.$pay->id.($order ? ' (order '.$order->order_number.')' : ''),
                ]);
                DocumentLine::create([
                    'document_type' => 'invoice', 'document_id' => $inv->id, 'product_id' => $product?->id,
                    'description' => $product?->name ?? 'MbunieHub sale', 'gl_account_id' => Accounts::id('sales_revenue'),
                    'quantity' => 1, 'unit_price' => $amount, 'line_total' => $amount,
                ]);
                $je = $this->ledger->post([
                    'date' => $date, 'memo' => 'Main-site sale: payment #'.$pay->id.' · '.$customer->name, 'source_type' => 'main_payment',
                    'source_id' => $pay->id, 'reference' => $pay->transaction_reference,
                ], [
                    ['account' => $bank->gl_account_id, 'debit' => $amount, 'money_account_id' => $bank->id],
                    ['account' => Accounts::id('sales_revenue'), 'credit' => $amount, 'party_type' => 'customer', 'party_id' => $customer->id],
                ]);
                $inv->update(['journal_entry_id' => $je->id]);
                InvoicePayment::create([
                    'number' => Numbering::next('RCT', (int) substr($date, 0, 4)), 'invoice_id' => $inv->id, 'money_account_id' => $bank->id,
                    'amount' => $amount, 'received_on' => $date, 'method' => $pay->payment_method, 'reference' => $pay->transaction_reference,
                    'journal_entry_id' => $je->id, 'created_by' => auth()->id(),
                ]);
                $count++;
            });
        }
        if ($count) {
            Audit::log('sales.imported', null, "{$count} main-site payment(s) imported into the ledger");
        }

        return $count;
    }

    /** Which money account receives each payment method (payment_method => money account id), kept in finance settings. */
    public function methodAccounts(): array
    {
        $map = json_decode((string) FinanceSettings::get('sales_method_accounts', '[]'), true);

        return is_array($map) ? array_filter($map) : [];
    }

    public function rememberMethodAccounts(array $map): void
    {
        FinanceSettings::set('sales_method_accounts', json_encode(array_filter($map + $this->methodAccounts())));
    }

    /**
     * Called the moment a main-site payment is approved: posts it to the account mapped to its
     * payment method. Returns 0 (and leaves it waiting on the Sales page) when its method has no account.
     */
    public function autoPost(int $paymentId): int
    {
        $method = DB::table('payments')->where('id', $paymentId)->where('status', 'approved')->value('payment_method');
        $accountId = $method ? ($this->methodAccounts()[$method] ?? null) : null;
        if (! $accountId) {
            return 0;
        }

        return $this->importMainSitePayments([$method => (int) $accountId], null, $paymentId);
    }

    /** Approved main-site payments not yet in the ledger, grouped by payment method. @return array<string, array{count:int,total:float}> */
    public function pendingByMethod(): array
    {
        $done = JournalEntry::where('source_type', 'main_payment')->pluck('source_id')->all();

        return DB::table('payments')->where('status', 'approved')->whereNotIn('id', $done ?: [0])
            ->selectRaw('COALESCE(payment_method, \'unknown\') as method, COUNT(*) as n, SUM(amount) as total')->groupBy('method')->orderByDesc('total')->get()
            ->mapWithKeys(fn ($r) => [$r->method => ['count' => (int) $r->n, 'total' => (float) $r->total]])->all();
    }

    public function pendingMainSitePayments(): int
    {
        $done = JournalEntry::where('source_type', 'main_payment')->pluck('source_id')->all();

        return DB::table('payments')->where('status', 'approved')->whereNotIn('id', $done ?: [0])->count();
    }

    private function refreshStatus(Invoice $inv): void
    {
        $inv->refresh();
        $inv->update(['status' => $inv->balance() <= Money::EPSILON ? 'paid' : ((float) $inv->amount_paid > 0 || (float) $inv->credited > 0 ? 'partially_paid' : 'issued')]);
    }

    private function allocateToInstallments(Invoice $inv, float $amount, ?int $first): void
    {
        $rows = $inv->installments()->where('status', 'open')->orderByRaw('id = ? desc', [$first ?? 0])->orderBy('sequence')->get();
        foreach ($rows as $row) {
            if ($amount <= 0) {
                break;
            }
            $take = min($amount, $row->balance());
            $row->increment('amount_paid', $take);
            $amount -= $take;
            if ($row->fresh()->balance() <= Money::EPSILON) {
                $row->update(['status' => 'paid']);
            }
        }
    }

    private function saveLines(string $type, int $id, array $lines): void
    {
        DocumentLine::where('document_type', $type)->where('document_id', $id)->delete();
        foreach ($lines as $l) {
            DocumentLine::create([
                'document_type' => $type, 'document_id' => $id, 'product_id' => $l['product_id'] ?? null ?: null,
                'description' => $l['description'], 'gl_account_id' => $l['gl_account_id'] ?? null ?: Accounts::id('sales_revenue'),
                'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'], 'tax_code_id' => $l['tax_code_id'] ?? null ?: null,
                'tax_amount' => $l['tax_amount'], 'line_total' => $l['line_total'],
            ]);
        }
    }

    private function nextCode(): string
    {
        $n = (int) Customer::max('id') + 1;
        do {
            $code = 'CUS-'.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while (Customer::where('code', $code)->exists());

        return $code;
    }
}
