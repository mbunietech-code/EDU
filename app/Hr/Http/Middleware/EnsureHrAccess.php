<?php

namespace App\Hr\Http\Middleware;

use App\Hr\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entry to the HR area through the normal MbunieHub login. Needs an active user
 * holding hr.access. Every request is written to the HR audit log with the user's
 * ID (page views, actions and refusals), so movement inside HR is always traceable.
 */
class EnsureHrAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->isActive() && $user->hasHrAccess(), 403, 'You do not have access to HR.');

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
