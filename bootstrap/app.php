<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\TwoFactorMiddleware;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Behind a local tunnel (ngrok) the browser uses https: trust that proxy only when told to.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: explode(',', $proxies));
        }

        $middleware->alias([
            'admin' => AdminMiddleware::class,
            '2fa' => TwoFactorMiddleware::class,
            'fin.auth' => \App\Finance\Http\Middleware\EnsureFinanceAccess::class,
            'fin.can' => \App\Finance\Http\Middleware\RequireFinancePermission::class,
            'ui.locale' => \App\Http\Middleware\SetUiLocale::class,
            'ui.translate' => \App\Http\Middleware\TranslateUi::class,
            'fin.unlocked' => \App\Finance\Http\Middleware\EnsureFinanceUnlocked::class,
            'hr.auth' => \App\Hr\Http\Middleware\EnsureHrAccess::class,
            'hr.can' => \App\Hr\Http\Middleware\RequireHrPermission::class,
            'hr.unlocked' => \App\Hr\Http\Middleware\EnsureHrUnlocked::class,
            'dm.auth' => \App\Digital\Http\Middleware\EnsureDigitalAccess::class,
            'dm.can' => \App\Digital\Http\Middleware\RequireDigitalPermission::class,
            'dm.unlocked' => \App\Digital\Http\Middleware\EnsureDigitalUnlocked::class,
            'vault.unlocked' => \App\Http\Middleware\EnsureVaultUnlocked::class,
            'research.contribute' => \App\Http\Middleware\EnsureCanWriteResearch::class,
            // Each route counts its own requests (Laravel's default shares one counter).
            'throttle' => \App\Http\Middleware\ThrottlePerRoute::class,
        ]);

        // The app: looking at (or acting on) something reads its notification there too.
        $middleware->api(append: [\App\Http\Middleware\ClearViewedNotifications::class]);

        // Already signed in and opening the sign-in page (e.g. in a new tab):
        // admins go to the admin panel, everyone else to their dashboard.
        $middleware->redirectUsersTo(fn (\Illuminate\Http\Request $request) => $request->user()?->is_admin
            ? route('admin.dashboard')
            : route('dashboard'));

        // RestrictGuests: meeting guests (guest links) may only use their one room.
        // TrackPageView: page views + unique devices for Reports -> Analytics.
        // EnsureUserIsActive: suspended accounts are signed out on their next request.
        $middleware->web(append: [\App\Http\Middleware\EnsureUserIsActive::class, \App\Http\Middleware\IdleLogout::class, \App\Http\Middleware\SettleLiveNotifications::class, \App\Http\Middleware\ClearViewedNotifications::class, UpdateLastSeen::class,\App\Http\Middleware\RestrictGuests::class, \App\Http\Middleware\TrackPageView::class, \App\Http\Middleware\SetUiLocale::class, \App\Http\Middleware\TranslateUi::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->report(function (\Throwable $e) {
            \App\Support\ErrorLogger::handle($e);
        });

        // HR business-rule failures show as a message on the page the user came from.
        $exceptions->render(function (\App\Hr\Support\HrException $e, \Illuminate\Http\Request $request) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->withInput()->with('error', $e->getMessage());
        });

        $exceptions->render(function (\App\Finance\Support\FinanceException $e, \Illuminate\Http\Request $request) {
            return $request->expectsJson() || $request->is('api/*') ? response()->json(['message' => $e->getMessage()], 422) : back()->withInput()->with('error', $e->getMessage());
        });

        $exceptions->render(function (\App\Digital\Support\DigitalException $e, \Illuminate\Http\Request $request) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->withInput()->with('error', $e->getMessage());
        });

        // "Page expired" (419) while pressing Renew on an order: no error page,
        // back on the order with a message asking for a new order instead.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() === 419 && $request->isMethod('POST')
                && preg_match('#^my-orders/(\d+)/renew$#', $request->path(), $m)) {
                return \App\Http\Controllers\User\OrderController::renewFailed($m[1], 'Your page expired before Renew was pressed.');
            }

            // A sign-in / sign-up form left open until its session timed out:
            // no error page, a fresh form with the email kept (never the password).
            if ($e->getStatusCode() === 419 && $request->isMethod('POST') && ! $request->expectsJson()) {
                $form = match ($request->path()) {
                    'login' => 'login',
                    'register' => 'register',
                    'forgot-password' => 'password.request',
                    default => null,
                };

                if ($form && \Illuminate\Support\Facades\Route::has($form)) {
                    return redirect()->route($form)
                        ->withInput($request->only('email'))
                        ->with('status', 'Your page expired, so we refreshed it. Please try again.');
                }
            }

            return null;
        });

        // Signed-in admins can opt into a detailed error page (Settings ->
        // Developer tools). Visitors are never affected.
        $exceptions->render(function (\Throwable $e, $request) {
            return \App\Support\AdminDebugRenderer::render($e, $request);
        });
    })->create();
