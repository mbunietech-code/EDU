<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** English by default; Kiswahili when the user chose it (one choice for Finance, HR and Digital Marketing). */
class SetUiLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $choice = $request->hasSession() ? $request->session()->get('ui_locale') : null;
        app()->setLocale($choice === 'sw' ? 'sw' : 'en');

        return $next($request);
    }
}
