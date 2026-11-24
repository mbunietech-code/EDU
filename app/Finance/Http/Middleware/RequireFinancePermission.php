<?php

namespace App\Finance\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Server-side permission check: fin.can:finance.approve
 * Several keys separated by | mean "any of".
 */
class RequireFinancePermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();
        foreach (explode('|', $permissions) as $p) {
            if ($user && $user->financeCan($p)) {
                return $next($request);
            }
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'You do not have permission for this action.'], 403);
        }

        abort(403, 'You do not have permission for this page or action ('.str_replace('|', ' or ', $permissions).').');
    }
}
