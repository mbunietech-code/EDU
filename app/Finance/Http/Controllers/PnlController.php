<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class PnlController extends Controller
{
    public function index(Request $request, ReportService $reports)
    {
        [$from, $to, $prevFrom, $prevTo] = $this->periods($request);
        $department = $request->integer('department') ?: null;
        $pnl = $reports->profitAndLoss($from, $to, $department);
        $prev = $reports->profitAndLoss($prevFrom, $prevTo, $department);
        $trend = $reports->monthlyTrend(6);
        $margins = array_map(fn ($m) => $m['revenue'] > 0 ? round($m['profit'] / $m['revenue'] * 100, 1) : 0, $trend);

        return view('finance.pnl.index', compact('pnl', 'prev', 'trend', 'margins', 'from', 'to', 'prevFrom', 'prevTo') + [
            'departments' => $this->departmentOptions(), 'preset' => $request->input('preset', 'this_month'),
        ]);
    }

    public function export(Request $request, ReportService $reports)
    {
        [$from, $to] = $this->periods($request);
        $pnl = $reports->profitAndLoss($from, $to, $request->integer('department') ?: null);

        return $this->csv("profit-and-loss-$from-to-$to.csv", $reports->toCsvRows('profit-loss', $pnl));
    }

    /** @return array{0:string,1:string,2:string,3:string} */
    private function periods(Request $request): array
    {
        $preset = $request->input('preset', 'this_month');
        [$from, $to] = match ($preset) {
            'last_month' => [today()->subMonthNoOverflow()->startOfMonth(), today()->subMonthNoOverflow()->endOfMonth()],
            'this_quarter' => [today()->firstOfQuarter(), today()],
            'this_year' => [today()->startOfYear(), today()],
            'custom' => [Carbon::parse($request->input('from', today()->startOfMonth())), Carbon::parse($request->input('to', today()))],
            default => [today()->startOfMonth(), today()],
        };
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $days = $from->diffInDays($to) + 1;
        $prevTo = $from->copy()->subDay();
        $prevFrom = $preset === 'this_year' ? $from->copy()->subYear() : ($preset === 'custom' ? $prevTo->copy()->subDays($days - 1) : $prevTo->copy()->startOfMonth()->subMonthsNoOverflow(in_array($preset, ['this_quarter']) ? 2 : 0));

        return [$from->toDateString(), $to->toDateString(), $prevFrom->toDateString(), $prevTo->toDateString()];
    }
}
