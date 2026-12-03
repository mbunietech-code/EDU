<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** English by default; Kiswahili or Chinese when the user chose it (one choice for the whole site). */
class SetUiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $choice = $request->hasSession() ? $request->session()->get('ui_locale') : null;
        app()->setLocale(in_array($choice, ['en', 'sw', 'zh'], true) ? $choice : 'en');

        return $next($request);
    }
}
