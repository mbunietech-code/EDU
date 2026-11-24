<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UiLocaleController extends Controller
{
    /** Remember the language for Finance, HR and Digital Marketing in this browser session. */
    public function __invoke(Request $request): RedirectResponse
    {
        $request->session()->put('ui_locale', $request->input('locale') === 'sw' ? 'sw' : 'en');

        return back();
    }
}
