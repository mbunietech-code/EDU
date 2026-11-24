<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\GlAccount;
use App\Finance\Services\BudgetService;
use App\Finance\Services\ReportService;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    public function index()
    {
        return view('finance.reports.index', ['catalog' => ReportService::CATALOG]);
    }

    public function show(Request $request, string $report, ReportService $reports, BudgetService $budgets)
    {
        abort_unless(isset(ReportService::CATALOG[$report]), 404);
        [$data, $from, $to] = $this->build($request, $report, $reports, $budgets);

        return view('finance.reports.show', [
            'report' => $report, 'meta' => ReportService::CATALOG[$report], 'data' => $data, 'from' => $from, 'to' => $to,
            'accounts' => GlAccount::postable()->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all(),
            'departments' => $this->departmentOptions(),
        ]);
    }

    public function export(Request $request, string $report, string $format, ReportService $reports, BudgetService $budgets)
    {
        abort_unless(isset(ReportService::CATALOG[$report]), 404);
        [$data, $from, $to] = $this->build($request, $report, $reports, $budgets);
        Audit::log('report.exported', null, ReportService::CATALOG[$report][0]." exported as {$format} ({$from} to {$to})");
        $name = "{$report}-{$to}";

        if ($format === 'csv') {
            return $this->csv("$name.csv", $reports->toCsvRows($report, $data));
        }

        return Pdf::loadView('finance.reports.pdf', [
            'report' => $report, 'meta' => ReportService::CATALOG[$report], 'data' => $data, 'from' => $from, 'to' => $to,
            'company' => FinanceSettings::all(),
        ])->setPaper('a4', in_array($report, ['ar-aging', 'ap-aging', 'general-ledger', 'budget-variance', 'sales-by-product'], true) ? 'landscape' : 'portrait')->download("$name.pdf");
    }

    /** @return array{0:array,1:string,2:string} */
    private function build(Request $request, string $report, ReportService $reports, BudgetService $budgets): array
    {
        $to = $request->date('to')?->toDateString() ?? today()->toDateString();
        $from = $request->date('from')?->toDateString() ?? today()->startOfYear()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $data = match ($report) {
            'balance-sheet' => $reports->balanceSheet($to),
            'profit-loss' => $reports->profitAndLoss($from, $to, $request->integer('department') ?: null),
            'cash-flow' => $reports->cashFlow($from, $to),
            'trial-balance' => $reports->trialBalance(null, $to),
            'ar-aging' => $reports->arAging($to),
            'ap-aging' => $reports->apAging($to),
            'budget-variance' => $budgets->variance((int) $request->input('year', FinanceSettings::fiscalYearOf($to)), $request->integer('department') ?: null),
            'sales-by-product' => $reports->salesByProduct($from, $to),
            'general-ledger' => $reports->generalLedger((int) ($request->input('account') ?: GlAccount::postable()->value('id')), $from, $to),
        };

        return [$data, $from, $to];
    }
}
