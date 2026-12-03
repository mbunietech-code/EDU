<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UiLocaleController extends Controller
{
    /** Remember the language for the whole site in this browser session. */
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = (string) $request->input('locale');
        $request->session()->put('ui_locale', in_array($locale, ['en', 'sw', 'zh'], true) ? $locale : 'en');

        return back();
    }
}
