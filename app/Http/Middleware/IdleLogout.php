<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use Closure;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff (admins and people with Finance, HR or Digital Marketing access) are signed out after 10 minutes
 * without activity. Activity is a page the person opened or a ping sent by the page while they move, type,
 * scroll or click. Background requests such as polling do NOT count, so a forgotten open tab cannot keep a
 * session alive. The live classroom also pings while the person is in the class, where listening, talking or
 * sharing the screen needs no mouse. Ordinary members of the public site are not affected.
 *
 * A quiet tab never reloads to find out whether its time is up (a page load counts as activity, so two quiet
 * tabs would keep each other signed in): it asks session.idle, which only answers and never counts.
 *
 * "Remember me" does not bring staff back: see onLogin().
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

    /**
     * The remember-me cookie only signs somebody in when their session is gone, so nothing says how long they
     * were away: for staff that counts as too long. The session is marked the moment it happens, because a
     * request can fail (page not found, say) after the cookie is read and before this middleware runs.
     */
    public static function onLogin(Login $event): void
    {
        $guard = Auth::guard($event->guard);

        if ($guard instanceof SessionGuard && $guard->viaRemember() && self::applies($event->user)) {
            session()->put('idle_last_activity', 1);
        }
    }

    /** Seconds until this session is signed out for being idle (never below 1 while it is still signed in). */
    public static function secondsLeft(Request $request): int
    {
        $last = (int) $request->session()->get('idle_last_activity', 0);

        return $last ? max(1, min(self::SECONDS, self::SECONDS - (time() - $last) + 1)) : self::SECONDS;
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

            $notice = 'You were signed out after 10 minutes without activity. Please sign in again.';

            if ($request->expectsJson() || $request->ajax()) {
                // The idle guard sends the tab to the sign-in page next, which should say why.
                if ($request->routeIs('session.idle', 'session.ping')) {
                    $session->flash('status', $notice);
                }

                return response()->json(['message' => 'Signed out after 10 minutes without activity.', 'idle' => true], 401);
            }

            return redirect()->route('login')->with('status', $notice);
        }

        // Only a page the person opened, or the page's own "I am still here" ping, counts as activity.
        if ($request->routeIs('session.ping') || (! $request->routeIs('session.idle') && ! $request->ajax() && ! $request->expectsJson())) {
            $session->put('idle_last_activity', time());
        }

        return $next($request);
    }
}
