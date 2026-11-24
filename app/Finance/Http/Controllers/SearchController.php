<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Services\InsightService;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request, InsightService $insight)
    {
        $q = trim((string) $request->input('q'));
        $results = mb_strlen($q) >= 2 ? $insight->search(mb_substr($q, 0, 80), $request->user()) : [];

        return view('finance.search', compact('q', 'results'));
    }
}
