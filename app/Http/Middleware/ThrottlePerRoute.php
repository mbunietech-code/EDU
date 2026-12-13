<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * The `throttle` alias. Laravel counts every unprefixed throttle:N,M route of a
 * user (or guest IP) together, so ordinary requests used up the small limits
 * and pages answered 429 on the first try. Here each route, per limit, counts
 * alone. Named limiters and explicit prefixes (throttle:6,1,api-pay) keep
 * working as before.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        // The parent recognises a named limiter only when called with 3 arguments.
        if (func_num_args() === 3 && is_string($maxAttempts) && ! is_null($this->limiter->limiter($maxAttempts))) {
            return parent::handle($request, $next, $maxAttempts);
        }

        if ($prefix === '' && $route = $request->route()) {
            $prefix = sha1(implode('|', $route->methods()).' '.$route->getDomain().$route->uri())
                .':'.$maxAttempts.','.$decayMinutes.':';
        }

        return parent::handle($request, $next, $maxAttempts, $decayMinutes, $prefix);
    }
}
