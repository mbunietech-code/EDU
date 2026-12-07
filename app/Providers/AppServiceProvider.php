<?php

namespace App\Providers;

use App\Listeners\PushDatabaseNotification;
use App\Services\MailSettingsService;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        require_once app_path('Hr/Support/helpers.php');
        require_once app_path('Finance/Support/helpers.php');
        $this->app->singleton(\App\Finance\Services\LedgerService::class);
        $this->app->singleton(\App\Finance\Services\ApprovalService::class);
        require_once app_path('Digital/Support/helpers.php');
        $this->app->singleton(\App\Digital\Services\Navigator::class);
        $this->app->singleton(\App\Hr\Services\Navigator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Staff are not signed back in by "Remember me": that would undo the idle sign-out.
        Event::listen(\Illuminate\Auth\Events\Login::class, [\App\Http\Middleware\IdleLogout::class, 'onLogin']);

        // A main-site payment that becomes approved is posted to the Finance ledger at once, in the
        // money account chosen for its method. A failure here never blocks the sale: the payment
        // simply stays on the Sales page as "waiting to import".
        $postSale = function (\App\Models\Payment $payment) {
            if ($payment->status !== 'approved') {
                return;
            }
            try {
                app(\App\Finance\Services\SalesService::class)->autoPost($payment->id);
            } catch (\Throwable $e) {
                report($e);
            }
        };
        \App\Models\Payment::created($postSale);
        \App\Models\Payment::updated(fn (\App\Models\Payment $p) => $p->wasChanged('status') ? $postSale($p) : null);

        // Finance navbar: approvals waiting and alerts.
        \Illuminate\Support\Facades\View::composer('components.fin.layout', function ($view) {
            $user = auth()->user();
            if (! $user) {
                return;
            }
            $view->with('finPendingCount', \App\Finance\Models\Approval::where('status', 'pending')->count());
            $view->with('finAlerts', \Illuminate\Support\Facades\Cache::remember('fin.alerts.'.$user->id, 30, fn () => app(\App\Finance\Services\InsightService::class)->alerts($user)));
        });

        // Digital Marketing navbar counters: approvals waiting, my tasks, open inbox, unread notifications.
        \Illuminate\Support\Facades\View::composer('components.dm.layout', function ($view) {
            if ($user = auth()->user()) {
                $view->with('dmBadges', app(\App\Digital\Services\Navigator::class)->badges($user));
            }
        });

        // HR navbar counters: approvals waiting for me, my tasks, unread messages, alerts.
        \Illuminate\Support\Facades\View::composer('components.hr.layout', function ($view) {
            if ($user = auth()->user()) {
                $view->with('hrBadges', app(\App\Hr\Services\Navigator::class)->badges($user));
            }
        });

        try {
            if (Schema::hasTable('settings')) {
                $this->app->make(MailSettingsService::class)->apply();
                $this->app->make(\App\Services\Payments\PaymentGatewaySettingsService::class)->apply();
            }
        } catch (\Throwable $e) {
            // Database not reachable/migrated yet (e.g. during initial setup) — skip.
        }

        Event::listen(NotificationSent::class, PushDatabaseNotification::class);

        // MHub app: a suspended (or inactive) account's tokens stop working at once (401,
        // so the app signs out), the same as the website (EnsureUserIsActive).
        \Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $isValid) => $isValid && ! ($token->tokenable instanceof \App\Models\User && ! $token->tokenable->isActive())
        );

        // Website chatbot: each message can cost money at the AI provider.
        // Secure research reader: own buckets, so reading pages never eats other routes' limits.
        \Illuminate\Support\Facades\RateLimiter::for('research-viewer', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(240)->by('rv:'.($request->user()?->id ?: $request->ip())));
        \Illuminate\Support\Facades\RateLimiter::for('research-viewer-stream', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('rvs:'.($request->user()?->id ?: $request->ip())));
        \Illuminate\Support\Facades\RateLimiter::for('research-viewer-send', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('rvx:'.($request->user()?->id ?: $request->ip())));

        // WordCraft document editor: autosave posts often, so it has its own bucket.
        \Illuminate\Support\Facades\RateLimiter::for('documents-save', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(90)->by('dsv:'.($request->user()?->id ?: $request->ip())));

        \Illuminate\Support\Facades\RateLimiter::for('documents-grammar', fn (\Illuminate\Http\Request $request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(12)->by('dgr:'.($request->user()?->id ?: $request->ip())));

        \Illuminate\Support\Facades\RateLimiter::for('chatbot', fn (\Illuminate\Http\Request $request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(6)->by('chatbot-min:'.$request->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perDay(60)->by('chatbot-day:'.$request->ip()),
        ]);
    }
}
