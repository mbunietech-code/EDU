<?php

namespace App\Finance\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super admins and executives (the MD) must also enter the Finance passcode. The unlock
 * lasts while they keep working and expires after 30 idle minutes.
 */
class EnsureFinanceUnlocked
{
    public const IDLE_SECONDS = 1800;

    public static function required($user): bool
    {
        return (bool) $user;   // everyone who reaches Finance enters their own passcode
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::required($request->user())) {
            return $next($request);
        }
        $at = (int) $request->session()->get('fin_unlocked_at', 0);
        if ($at && (time() - $at) < self::IDLE_SECONDS) {
            $request->session()->put('fin_unlocked_at', time());

            return $next($request);
        }
        $request->session()->forget('fin_unlocked_at');
        if ($request->isMethod('GET')) {
            $request->session()->put('fin_intended', $request->fullUrl());
        }

        return redirect()->route('fin.passcode');
    }
}
