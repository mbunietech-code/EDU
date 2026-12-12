<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\NotificationSeen;
use App\Support\NotificationTarget;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening the thing a notification is about counts as seeing it, so it leaves the bell without
 * anyone having to clear it: on the website (by the page's address, and by which record it shows),
 * in the app, and when the thing is acted on (approve, reject, resolve). Staff alerts leave every
 * admin's bell, not just the viewer's (see NotificationSeen). Rows are only marked read.
 */
class ClearViewedNotifications
{
    /** Landing pages: arriving there says nothing about what was read. */
    private const IGNORED = ['', 'dashboard', 'admin'];

    public function __construct(private NotificationSeen $seen)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // A page a person opens is cleared before it is drawn, so its own counts are already right.
        $page = $this->isPageVisit($request);
        if ($page) {
            $this->safely(function () use ($request) {
                $this->clearByAddress($request);
                $this->clearByRecord($request);
            });
        }

        $response = $next($request);

        // App screens and actions count only once they have succeeded.
        if (! $page && $response->getStatusCode() < 400 && (! $request->isMethod('GET') || $request->is('api/*'))) {
            $this->safely(fn () => $this->clearByRecord($request));
        }

        return $response;
    }

    private function safely(Closure $clear): void
    {
        try {
            $clear();
        } catch (\Throwable $e) {
            report($e); // never block a page because of a notice
        }
    }

    /** Only a page a person opens on the website: not saves, background polling or browser prefetching. */
    private function isPageVisit(Request $request): bool
    {
        return $request->isMethod('GET') && ! $request->is('api/*') && ! $request->ajax() && ! $request->expectsJson()
            && ! str_contains((string) $request->headers->get('Sec-Purpose', $request->headers->get('Purpose', '')), 'prefetch');
    }

    private function clearByRecord(Request $request): void
    {
        $user = $request->user();
        $route = $request->route();
        $action = $route?->getActionName();
        if (! $user instanceof User || ! isset(NotificationSeen::ACTIONS[$action])) {
            return;
        }

        $param = NotificationSeen::ACTIONS[$action][1];
        $this->seen->saw($user, $action, $param === null ? null : $route->parameter($param));
    }

    private function clearByAddress(Request $request): void
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return;
        }

        $path = trim($request->getPathInfo(), '/');
        if (in_array($path, self::IGNORED, true)) {
            return;
        }

        $seen = $user->unreadNotifications()->limit(500)->get()
            ->filter(function ($notification) use ($request, $user, $path) {
                $url = NotificationTarget::url($notification, $user);

                return $url !== null && $this->isThisPage($url, $request, $path);
            });

        if ($seen->isNotEmpty()) {
            $user->unreadNotifications()->whereKey($seen->modelKeys())->update(['read_at' => now()]);
            $seen->each(fn ($notification) => $this->seen->shareWithTeam($notification, $user));
        }
    }

    /** Same path, and every query value the link carries (extra ones such as ?page= do not matter). */
    private function isThisPage(string $url, Request $request, string $path): bool
    {
        // Targets are full URLs on this site, so compare what comes after the site root.
        $relative = ltrim(substr($url, strlen(url('/'))), '/');
        $parts = parse_url('http://site/'.$relative) ?: [];

        if (trim($parts['path'] ?? '', '/') !== $path) {
            return false;
        }

        parse_str($parts['query'] ?? '', $wanted);
        foreach ($wanted as $key => $value) {
            if ($request->query($key) !== $value) {
                return false;
            }
        }

        return true;
    }
}
