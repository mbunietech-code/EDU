<?php

namespace App\Digital\Http\Middleware;

use App\Digital\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entry to the Digital Marketing area through the normal MbunieHub login. Needs an active user
 * holding digital.access. Every request is written to the Digital Marketing audit log with the user's
 * ID (page views, actions and refusals), so movement inside Digital Marketing is always traceable.
 */
class EnsureDigitalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->isActive() && $user->hasDigitalAccess(), 403, 'You do not have access to Digital Marketing.');

        return $next($request);
    }

    /** Runs after the response, so the final status (200, 302, 403, 422…) is recorded too. */
    public function terminate(Request $request, Response $response): void
    {
        $user = $request->user();
        if (! $user) {
            return;
        }
        $status = $response->getStatusCode();
        $path = '/'.ltrim($request->path(), '/');   // never the query string: it can carry names or search terms
        try {
            Audit::log(
                $status === 403 ? 'access.denied' : 'access.'.strtolower($request->method()),
                null,
                sprintf('User #%d %s · %s %s → %d', $user->id, $user->name, $request->method(), $path, $status),
                ['route' => $request->route()?->getName(), 'status' => $status],
            );
        } catch (\Throwable $e) {
            report($e);   // a logging fault must not break the page
        }
    }
}
