<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Services\ProductFundService;
use Illuminate\Http\Request;

class ProductFundController extends Controller
{
    public function index(Request $request, ProductFundService $funds)
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = $data['from'] ?? null;
        $to = $data['to'] ?? null;

        return view('finance.funds.index', ['overview' => $funds->overview($from, $to), 'from' => $from, 'to' => $to,
            'products' => \Illuminate\Support\Facades\DB::table('products')->orderBy('name')->pluck('name', 'id')->all()]);
    }

    public function update(Request $request, ProductFundService $funds)
    {
        $data = $request->validate(['product_id' => ['required', 'integer', 'exists:products,id'], 'percent' => ['required', 'numeric', 'min:0', 'max:100']]);
        $funds->setPercent((int) $data['product_id'], (float) $data['percent']);

        return $this->done('Product fund percentage saved.');
    }
}
