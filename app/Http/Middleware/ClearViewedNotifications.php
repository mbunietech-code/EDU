<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\NotificationTarget;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening the page a notification points to counts as seeing it, so it leaves
 * the bell without anyone having to clear it. Runs before the page is drawn,
 * so the counts on that same page are already right. The row is only marked
 * read, never deleted.
 */
class ClearViewedNotifications
{
    /** Landing pages: arriving there says nothing about what was read. */
    private const IGNORED = ['', 'dashboard', 'admin'];

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->clear($request);
        } catch (\Throwable $e) {
            report($e); // never block a page because of a notice
        }

        return $next($request);
    }

    private function clear(Request $request): void
    {
        $user = $request->user();

        // Only a page a person opens: not saves, background polling or browser prefetching.
        if (! $user instanceof User || ! $request->isMethod('GET') || $request->ajax() || $request->expectsJson()
            || str_contains((string) $request->headers->get('Sec-Purpose', $request->headers->get('Purpose', '')), 'prefetch')) {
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
