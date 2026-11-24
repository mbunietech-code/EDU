<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Services\InsightService;
use Illuminate\Http\Request;

class HelpController extends Controller
{
    public function index()
    {
        return view('finance.help');
    }

    public function alerts(Request $request, InsightService $insight)
    {
        return view('finance.alerts', ['alerts' => $insight->alerts($request->user())]);
    }
}
