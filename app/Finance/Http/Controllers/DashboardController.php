<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\Approval;
use App\Finance\Models\Bill;
use App\Finance\Models\Invoice;
use App\Finance\Services\BusinessModelService;
use App\Finance\Services\InsightService;
use App\Finance\Services\PettyCashService;
use App\Finance\Services\ReportService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function home()
    {
        // Executive viewers and accountants land on the dashboard; others on the first module they can open.
        $first = collect(config('finance.modules'))->first(fn ($m) => fin_can($m['perm']));

        return redirect()->route($first['route'] ?? 'fin.profile');
    }

    public function index(Request $request, InsightService $insight, ReportService $reports, BusinessModelService $model, PettyCashService $petty)
    {
        $range = $request->input('range', 'month');
        [$from, $to] = $range === 'custom' ? $this->period($request) : $this->period($request->merge(['from' => null, 'to' => null]), $range);

        $kpi = $insight->kpis($from, $to);
        $trend = $reports->monthlyTrend(6);
        $overdue = Invoice::with('customer')->whereIn('status', Invoice::OPEN_STATUSES)->whereDate('due_date', '<', today())
            ->orderBy('due_date')->take(6)->get();
        $billsDue = Bill::with('supplier')->whereIn('status', Bill::OPEN_STATUSES)->whereDate('due_date', '<=', today()->addDays(14))
            ->orderBy('due_date')->take(6)->get();
        $approvals = fin_can('finance.view') ? Approval::with('requester')->where('status', 'pending')->latest('requested_at')->take(6)->get() : collect();
        $pnl = $reports->profitAndLoss($from, $to);
        $business = $model->overview($from, $to);
        $pettyCash = $petty->overview();
        $topProducts = collect($business['rows'])->sortByDesc('gross')->take(6)->values();

        return view('finance.dashboard', compact('kpi', 'trend', 'overdue', 'billsDue', 'approvals', 'from', 'to', 'range', 'pnl',
            'business', 'pettyCash', 'topProducts'));
    }

    public function export(InsightService $insight, ReportService $reports, Request $request)
    {
        [$from, $to] = $this->period($request);
        $k = $insight->kpis($from, $to);
        $rows = [['MbunieHub Finance dashboard', "$from to $to"], ['Metric', 'Value (TZS)']];
        foreach (['cash' => 'Cash balance', 'receivables' => 'Receivables', 'payables' => 'Payables', 'revenue' => 'Revenue',
            'expenses' => 'Expenses', 'net_profit' => 'Net profit', 'overdue_ar_amount' => 'Overdue receivables'] as $key => $label) {
            $rows[] = [$label, $k[$key]];
        }
        $rows[] = [];
        $rows[] = ['Month', 'Revenue', 'Expenses', 'Profit', 'Closing cash'];
        foreach ($reports->monthlyTrend(6) as $m) {
            $rows[] = [$m['label'], $m['revenue'], $m['expenses'], $m['profit'], $m['cash']];
        }

        return $this->csv("finance-dashboard-$to.csv", $rows);
    }
}
