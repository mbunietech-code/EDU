<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff (admins and people with Finance, HR or Digital Marketing access) are signed out after 10 minutes
 * without activity. Activity is a page the person opened or a ping sent by the page while they move, type,
 * scroll or click. Background requests such as polling do NOT count, so a forgotten open tab cannot keep a
 * session alive. The live classroom also pings while the person is in the class, where listening, talking or
 * sharing the screen needs no mouse. Ordinary members of the public site are not affected.
 */
class IdleLogout
{
    public const SECONDS = 600;

    public static function applies($user): bool
    {
        if (! $user) {
            return false;
        }
        foreach (['hasFinanceAccess', 'hasHrAccess', 'hasDigitalAccess'] as $check) {
            if (method_exists($user, $check) && $user->{$check}()) {
                return true;
            }
        }

        return (bool) $user->is_admin;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! self::applies($user) || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $last = (int) $session->get('idle_last_activity', 0);

        if ($last && (time() - $last) > self::SECONDS) {
            try {
                ActivityLog::log('idle_logout', 'User', (int) $user->id, ['idle_minutes' => intdiv(self::SECONDS, 60)]);
            } catch (\Throwable $e) {
                report($e);
            }
            Auth::guard()->logout();
            $session->invalidate();
            $session->regenerateToken();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => 'Signed out after 10 minutes without activity.', 'idle' => true], 401);
            }

            return redirect()->route('login')->with('status', 'You were signed out after 10 minutes without activity. Please sign in again.');
        }

        // Only a page the person opened, or the page's own "I am still here" ping, counts as activity.
        if ($request->routeIs('session.ping') || (! $request->ajax() && ! $request->expectsJson())) {
            $session->put('idle_last_activity', time());
        }

        return $next($request);
    }
}
