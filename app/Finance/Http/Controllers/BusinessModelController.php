<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Services\BusinessModelService;
use Illuminate\Http\Request;

class BusinessModelController extends Controller
{
    public function index(Request $request, BusinessModelService $model)
    {
        [$from, $to] = $this->period($request);

        return view('finance.model.index', $model->overview($from, $to) + ['from' => $from, 'to' => $to]);
    }

    public function updateCosts(Request $request, BusinessModelService $model)
    {
        $data = $request->validate([
            'costs' => ['required', 'array'],
            'costs.*' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);

        $model->updateCosts($data['costs']);

        return $this->done('Product costs saved. Capital and the profit pool have been recalculated.');
    }
}
