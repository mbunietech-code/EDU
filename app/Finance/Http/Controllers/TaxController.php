<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\GlAccount;
use App\Finance\Models\StatutoryReturn;
use App\Finance\Models\TaxCode;
use App\Finance\Models\TaxObligation;
use App\Finance\Services\AttachmentService;
use App\Finance\Services\TaxService;
use App\Finance\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class TaxController extends Controller
{
    public function index(Request $request, TaxService $tax)
    {
        $tab = $request->input('tab', 'calendar');
        $from = $request->date('from')?->toDateString() ?? today()->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? today()->toDateString();
        $register = in_array($tab, ['register', 'withholding'], true) ? $tax->register($from, $to) : null;
        $obligations = TaxObligation::with(['preparer'])->orderBy('due_date')->get();
        $statutory = StatutoryReturn::with('period')->where('status', '!=', 'paid')->orderBy('due_date')->get();
        $calendar = $obligations->whereNotIn('status', ['paid'])->map(fn ($o) => ['date' => $o->due_date, 'title' => $o->approvalTitle(), 'amount' => $o->amount,
            'status' => $o->isOverdue() ? 'overdue' : $o->status, 'url' => route('fin.tax.show', $o)])
            ->merge($statutory->map(fn ($r) => ['date' => $r->due_date, 'title' => strtoupper($r->type).' · '.$r->period?->name, 'amount' => $r->amount,
                'status' => $r->isOverdue() ? 'overdue' : $r->status, 'url' => route('fin.payroll.index', ['tab' => 'statutory'])]))
            ->sortBy(fn ($r) => $r['date']->format('Ymd'))->values();
        $codes = TaxCode::with('account')->orderBy('kind')->orderBy('code')->get();
        $dueSoon = $calendar->filter(fn ($r) => $r['date']->lte(today()->addDays(14)))->count();
        $filed = TaxObligation::whereIn('status', ['filed', 'paid'])->whereYear('filed_at', today()->year)->count();

        return view('finance.tax.index', compact('tab', 'register', 'obligations', 'calendar', 'codes', 'dueSoon', 'filed', 'from', 'to') + [
            'liabilityAccounts' => GlAccount::postable()->whereIn('type', ['liability', 'asset'])->where('subtype', 'tax')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all(),
        ]);
    }

    public function show(TaxObligation $obligation, TaxService $tax)
    {
        $obligation->load(['liabilityAccount', 'moneyAccount', 'preparer', 'verifier', 'journal.lines.account']);
        $suggested = $tax->suggestedAmount($obligation->tax_type, $obligation->period_start->toDateString(), $obligation->period_end->toDateString());

        return view('finance.tax.show', ['o' => $obligation, 'suggested' => $suggested, 'moneyOptions' => $this->moneyOptions()]);
    }

    public function store(Request $request, TaxService $tax)
    {
        $data = $request->validate([
            'tax_type' => ['required', Rule::in(array_keys(TaxObligation::TYPES))],
            'authority' => ['required', 'string', 'max:80'],
            'period_month' => ['required', 'date_format:Y-m'],
            'due_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $m = Carbon::createFromFormat('Y-m', $data['period_month'])->startOfMonth();
        $o = $tax->create($data + [
            'period_label' => $m->format('M Y'), 'period_start' => $m->toDateString(), 'period_end' => $m->copy()->endOfMonth()->toDateString(),
            'amount' => $tax->suggestedAmount($data['tax_type'], $m->toDateString(), $m->copy()->endOfMonth()->toDateString()),
        ]);

        return $this->done('Obligation created with the amount suggested from the ledger.', route('fin.tax.show', $o));
    }

    public function prepare(Request $request, TaxObligation $obligation, TaxService $tax)
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $tax->prepare($obligation, (float) $data['amount'], $data['notes'] ?? null);

        return $this->done('Schedule prepared. Another person verifies it next.');
    }

    public function verify(TaxObligation $obligation, TaxService $tax)
    {
        $tax->verify($obligation);

        return $this->done('Verified and sent to the Head of Finance for approval.');
    }

    public function file(Request $request, TaxObligation $obligation, TaxService $tax, AttachmentService $files)
    {
        $data = $request->validate(['filing_reference' => ['required', 'string', 'max:120'], 'evidence' => ['nullable', ...AttachmentService::RULE]]);
        $tax->markFiled($obligation, $data['filing_reference']);
        $files->store($obligation, $request->file('evidence'));

        return $this->done('Filing recorded with its reference.');
    }

    public function pay(Request $request, TaxObligation $obligation, TaxService $tax)
    {
        $data = $request->validate([
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $tax->pay($obligation, $data['money_account_id'], $data['paid_on'], $data['reference'] ?? null);

        return $this->done('Tax payment recorded and posted.');
    }

    public function storeCode(Request $request)
    {
        $data = $this->codeData($request, null);
        $c = TaxCode::create($data);
        Audit::log('tax_code.created', $c, 'Tax code created: '.$c->label());

        return $this->done('Tax code added.');
    }

    public function updateCode(Request $request, TaxCode $code)
    {
        $before = $code->only(['rate', 'is_active']);
        $code->update($this->codeData($request, $code));
        Audit::log('tax_code.updated', $code, 'Tax code changed: '.$code->label(), ['before' => $before]);

        return $this->done('Tax code updated. Only new documents use the new rate.');
    }

    private function codeData(Request $request, ?TaxCode $code): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('finance_tax_codes', 'code')->ignore($code?->id)],
            'name' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(array_keys(TaxCode::KINDS))],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'applies_to' => ['required', 'in:sales,purchases,both'],
            'gl_account_id' => ['nullable', 'integer', 'exists:finance_gl_accounts,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return $data + ['is_active' => $request->boolean('is_active', true)];
    }
}
