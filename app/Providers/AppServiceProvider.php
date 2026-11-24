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
        require_once app_path('Digital/Support/helpers.php');
        $this->app->singleton(\App\Digital\Services\Navigator::class);
        $this->app->singleton(\App\Hr\Services\Navigator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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
        \Illuminate\Support\Facades\RateLimiter::for('chatbot', fn (\Illuminate\Http\Request $request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(6)->by('chatbot-min:'.$request->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perDay(60)->by('chatbot-day:'.$request->ip()),
        ]);
    }
}
