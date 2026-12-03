<?php

namespace App\Digital\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Kiswahili / English, remembered in the session. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $l = $request->hasSession() ? $request->session()->get('ui_locale') : null;
        app()->setLocale(in_array($l, ['en', 'sw', 'zh'], true) ? $l : 'en');

        return $next($request);
    }
}
