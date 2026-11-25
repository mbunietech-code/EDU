<?php

namespace App\Http\Middleware;

use App\Services\Learning\LiveNotificationSettler;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Closes a person's old live-class notices ("Missed class") before their bell and badge are drawn. */
class SettleLiveNotifications
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            LiveNotificationSettler::settle($request->user());
        } catch (\Throwable $e) {
            report($e); // never block a page because of a notice
        }

        return $next($request);
    }
}
