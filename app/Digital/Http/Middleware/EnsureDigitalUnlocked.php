<?php

namespace App\Digital\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Super admins and executives (the MD) must also enter the Digital Marketing passcode. The unlock
 * lasts while they keep working and expires after 30 idle minutes.
 */
class EnsureDigitalUnlocked
{
    public const IDLE_SECONDS = 1800;

    public static function required($user): bool
    {
        return $user && ($user->isSuperAdmin() || $user->is_admin);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::required($request->user())) {
            return $next($request);
        }
        $at = (int) $request->session()->get('dm_unlocked_at', 0);
        if ($at && (time() - $at) < self::IDLE_SECONDS) {
            $request->session()->put('dm_unlocked_at', time());

            return $next($request);
        }
        $request->session()->forget('dm_unlocked_at');
        if ($request->isMethod('GET')) {
            $request->session()->put('dm_intended', $request->fullUrl());
        }

        return redirect()->route('dm.passcode');
    }
}
