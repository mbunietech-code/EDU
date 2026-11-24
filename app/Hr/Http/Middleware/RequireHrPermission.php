<?php

namespace App\Hr\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** hr.can:hr.recruit|hr.people.view — any of the keys. "team" = line managers too. */
class RequireHrPermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();
        foreach (explode('|', $permissions) as $p) {
            if ($p === 'team' && $user && ($user->hrCan('hr.people.view') || $user->isLineManager())) {
                return $next($request);
            }
            if ($user && $user->hrCan($p)) {
                return $next($request);
            }
        }
        abort(403, 'Your HR role does not allow this page or action.');
    }
}
