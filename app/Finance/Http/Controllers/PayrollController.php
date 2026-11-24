<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\PayrollPeriod;
use App\Finance\Models\StatutoryReturn;
use App\Finance\Services\LedgerService;
use App\Finance\Services\PayrollService;
use App\Finance\Support\Accounts;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceException;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    public function index(Request $request, LedgerService $ledger)
    {
        $tab = $request->input('tab', 'runs');
        $periods = PayrollPeriod::withCount('items')->orderByDesc('period_month')->paginate(12)->withQueryString();
        $latest = PayrollPeriod::whereIn('status', ['approved', 'paid'])->orderByDesc('period_month')->first();
        $waiting = PayrollPeriod::whereIn('status', ['submitted', 'reviewed', 'pending_approval'])->count();
        $unpaid = PayrollPeriod::where('status', 'approved')->sum('net_pay');
        $liabilities = [];
        foreach (['payroll_payable' => 'Net salaries payable', 'paye_payable' => 'PAYE', 'nssf_payable' => 'NSSF', 'sdl_payable' => 'SDL', 'wcf_payable' => 'WCF', 'payroll_deductions' => 'Other deductions'] as $key => $label) {
            $liabilities[$label] = -$ledger->balance(Accounts::id($key));
        }
        $returns = $tab === 'statutory' ? StatutoryReturn::with('period')->orderByDesc('due_date')->paginate(20)->withQueryString() : null;
        $paid = $tab === 'payments' ? PayrollPeriod::with('moneyAccount')->where('status', 'paid')->orderByDesc('paid_at')->paginate(12)->withQueryString() : null;
        $components = in_array($tab, ['allowances', 'deductions'], true) ? PayrollPeriod::whereIn('status', ['approved', 'paid', 'reviewed', 'submitted', 'pending_approval'])->orderByDesc('period_month')->take(12)->get() : collect();

        return view('finance.payroll.index', compact('tab', 'periods', 'latest', 'waiting', 'unpaid', 'liabilities', 'returns', 'paid', 'components') + ['moneyOptions' => $this->moneyOptions()]);
    }

    public function show(PayrollPeriod $period, PayrollService $payroll)
    {
        $period->load(['items', 'statutoryReturns', 'moneyAccount', 'submitter', 'reviewer', 'journal.lines.account']);
        $issues = in_array($period->status, ['submitted', 'reviewed'], true) ? $payroll->check($period) : [];

        return view('finance.payroll.show', ['period' => $period, 'issues' => $issues, 'moneyOptions' => $this->moneyOptions()]);
    }

    /**
     * Local stand-in for the HR system: upload the HR-approved payroll export
     * (JSON as produced by the HR API contract, or CSV with one row per person).
     */
    public function import(Request $request, PayrollService $payroll)
    {
        $data = $request->validate([
            'period_month' => ['required', 'date_format:Y-m'],
            'hr_reference' => ['nullable', 'string', 'max:80'],
            'file' => ['required', 'file', 'max:2048', 'mimes:json,csv,txt'],
        ]);
        $raw = file_get_contents($request->file('file')->getRealPath());
        $items = [];
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $items = $json['items'] ?? $json;
        } else {
            $lines = array_filter(array_map('trim', preg_split('/\r\n|\n|\r/', $raw)));
            $header = array_map(fn ($h) => strtolower(trim($h, " \"\xEF\xBB\xBF")), str_getcsv((string) array_shift($lines), ',', '"', '\\'));
            foreach ($lines as $l) {
                $cols = str_getcsv($l, ',', '"', '\\');
                if (count($cols) === count($header)) {
                    $items[] = array_combine($header, $cols);
                }
            }
        }
        if (! $items) {
            throw new FinanceException('No payroll lines found in the file. See Help on the payroll page for the format.');
        }
        $period = $payroll->receiveFromHr(['period_month' => $data['period_month'].'-01', 'hr_reference' => $data['hr_reference'] ?? 'HR upload', 'items' => $items]);
        Audit::log('payroll.file_imported', $period, 'HR payroll file uploaded by Finance: '.$request->file('file')->getClientOriginalName());

        return $this->done("Payroll {$period->name} received ({$period->staff_count} staff). Review it next.", route('fin.payroll.show', $period));
    }

    public function review(PayrollPeriod $period, PayrollService $payroll)
    {
        $payroll->review($period);

        return $this->done('Payroll reviewed. Totals match the staff lines. Send it for approval next.');
    }

    public function returnToHr(Request $request, PayrollPeriod $period, PayrollService $payroll)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $payroll->returnToHr($period, $data['reason']);

        return $this->done('Payroll returned to HR with your reason.');
    }

    public function submit(PayrollPeriod $period, PayrollService $payroll)
    {
        $payroll->submitForApproval($period);

        return $this->done('Payroll sent to the Head of Finance for approval.');
    }

    public function pay(Request $request, PayrollPeriod $period, PayrollService $payroll)
    {
        $data = $request->validate([
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $payroll->pay($period, $data['money_account_id'], $data['paid_on'], $data['reference'] ?? null);

        return $this->done('Payout authorised and posted. Make the bank / mobile money transfers if not already done.');
    }

    public function payStatutory(Request $request, StatutoryReturn $return, PayrollService $payroll)
    {
        $data = $request->validate([
            'money_account_id' => ['required', 'integer', 'exists:finance_money_accounts,id'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $payroll->payStatutory($return, $data['money_account_id'], $data['paid_on'], $data['reference'] ?? null);

        return $this->done(strtoupper($return->type).' payment recorded and posted.');
    }
}
