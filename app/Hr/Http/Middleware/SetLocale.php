<?php

namespace App\Hr\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Navbar 10: Kiswahili / English, remembered in the session. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale(in_array($request->session()->get('ui_locale'), ['en', 'sw', 'zh'], true) ? $request->session()->get('ui_locale') : 'en');

        return $next($request);
    }
}
