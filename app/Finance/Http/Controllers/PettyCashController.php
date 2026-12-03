<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Models\PettyCashItem;
use App\Finance\Models\PettyCashPeriod;
use App\Finance\Services\PettyCashService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PettyCashController extends Controller
{
    public function index(Request $request, PettyCashService $petty)
    {
        $data = $petty->overview($request->input('month'));

        $monthKey = $data['month']->toDateString();

        return view('finance.petty-cash.index', $data + [
            'months' => $petty->monthOptions(),
            'categories' => PettyCashService::CATEGORIES,
            'sources' => PettyCashService::SOURCES,
            'selectedMonth' => $monthKey,
            'defaultItemDate' => $monthKey === today()->startOfMonth()->toDateString() ? today()->toDateString() : $monthKey,
        ]);
    }

    public function saveMonth(Request $request, PettyCashService $petty)
    {
        $data = $request->validate([
            'month' => ['required', 'date'],
            'target_amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'top_up_amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'source' => ['required', Rule::in(array_keys(PettyCashService::SOURCES))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $period = $petty->saveMonth($data['month'], $data);

        return $this->done('Petty cash month saved.', route('fin.petty-cash.index', ['month' => $period->month->format('Y-m')]));
    }

    public function storeItem(Request $request, PettyCashService $petty)
    {
        $data = $request->validate([
            'month' => ['required', 'date'],
            'spent_at' => ['required', 'date'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999'],
        ]);

        $month = Carbon::parse($data['month'])->startOfMonth();
        $period = PettyCashPeriod::query()->whereDate('month', $month)->first();
        if (! $period) {
            return back()->withErrors(['month' => 'Start '.$month->format('F Y').' first: set the target and top-up, then add spending.']);
        }

        $petty->addItem($period, $data);

        return $this->done('Petty cash spending added.', route('fin.petty-cash.index', ['month' => $month->format('Y-m')]));
    }

    public function destroyItem(PettyCashItem $item, PettyCashService $petty)
    {
        $month = $item->period?->month?->format('Y-m');
        $petty->deleteItem($item);

        return $this->done('Petty cash spending removed.', $month ? route('fin.petty-cash.index', ['month' => $month]) : null);
    }
}
