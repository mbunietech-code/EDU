<?php

namespace App\Digital\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** dm.can:digital.spend|digital.budget — any of the keys. Server-side, never just hidden buttons (p.20). */
class RequireDigitalPermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        $user = $request->user();
        foreach (explode('|', $permissions) as $p) {
            if ($user && $user->dmCan($p)) {
                return $next($request);
            }
        }
        abort(403, 'Your Digital Marketing role does not allow this page or action.');
    }
}
