<?php

use App\Console\Commands\OptimizationScanCommand;
use App\Console\Commands\ProcessExpiryCommand;
use Illuminate\Support\Facades\Schedule;

// The queue (emails, in-app notifications, recording imports). Shared hosting
// has no long-running worker, so the cron runs one every minute: first drop
// jobs that waited too long (no stale emails after an outage), then work the
// queue for up to 50 s in the background. withoutOverlapping keeps a long job
// (a recording import may take 30 min) from being picked up twice.
Schedule::command('queue:prune-stale')->everyMinute()->withoutOverlapping();
Schedule::command('queue:work', ['database', '--queue=default', '--stop-when-empty', '--max-time=50', '--tries=3', '--sleep=1'])
    ->everyMinute()
    ->withoutOverlapping(35)
    ->runInBackground();

Schedule::command(ProcessExpiryCommand::class)->dailyAt('00:05');

Schedule::command(OptimizationScanCommand::class)->dailyAt('02:00');

Schedule::command(\App\Console\Commands\ChatAutoReplyCommand::class)->everyMinute();

// Bulk emails go out a few a minute so the mail server's hourly limit is never hit.
Schedule::command(\App\Console\Commands\BulkMailSendCommand::class)->everyMinute()->withoutOverlapping();

// Video help calls nobody answered become "missed" (polls do it too; this covers closed pages).
Schedule::command(\App\Console\Commands\VideoHelpExpireCommand::class)->everyMinute()->withoutOverlapping();

// AI Assistant watchman: rings admins (popup + app push) about new errors, payments
// waiting for approval, customers waiting in chat and missed video help calls.
Schedule::command(\App\Console\Commands\AiWatchCommand::class)->everyMinute()->withoutOverlapping();
Schedule::command(\App\Console\Commands\AiTriageCommand::class)->everyTwoMinutes()->withoutOverlapping();

// Learning (ROOM) — live-room reminders & housekeeping
Schedule::command(\App\Console\Commands\LearningSendRemindersCommand::class)->everyMinute()->withoutOverlapping();

Schedule::command(\App\Console\Commands\LearningCloseStaleRoomsCommand::class)->everyTenMinutes();

// Live classes end for everyone when their planned time is up (also enforced on every classroom poll).
Schedule::command(\App\Console\Commands\LearningEndOverdueRoomsCommand::class)->everyMinute()->withoutOverlapping();

Schedule::command(\App\Console\Commands\LearningPurgeTrashCommand::class)->dailyAt('03:10');

Schedule::command(\App\Console\Commands\LearningCleanupUploadsCommand::class)->hourly();

Schedule::command(\App\Console\Commands\PaymentsSyncGatewayCommand::class)->everyMinute()->withoutOverlapping();

// Paid Mbunie VPN orders the VPN server couldn't activate yet (it was unreachable).
Schedule::command(\App\Console\Commands\MvpnRetryActivationsCommand::class)->everyFiveMinutes()->withoutOverlapping();

// Company assets ending soon, and team tasks due / overdue: morning reminders.
Schedule::command(\App\Console\Commands\AssetsRemindCommand::class)->dailyAt('07:00')->withoutOverlapping();
Schedule::command(\App\Console\Commands\CalendarRemindCommand::class)->dailyAt('07:10')->withoutOverlapping();
Schedule::command(\App\Console\Commands\TasksRemindCommand::class)->dailyAt('07:05')->withoutOverlapping();
// Research work requests due within two days or overdue: warn the assignee (or the team).
Schedule::command(\App\Console\Commands\ResearchRequestsDeadlineCommand::class)->dailyAt('07:10')->withoutOverlapping();

// Staff alerts whose matter has already been dealt with leave every admin's bell by themselves,
// and plain news (nothing to do about it) leaves anyone's bell after a day.
Schedule::call(function () {
    $seen = app(\App\Services\NotificationSeen::class);
    $seen->settleHandled();
    $seen->closeOldNews();
})
    ->name('notifications:settle-handled')->everyTenMinutes()->withoutOverlapping();

// Copy the VPN's plans onto the EduHub "vpn" product (prices live in Mbunie VPN → Plans).
Schedule::command('mvpn:sync-plans')->hourly()->withoutOverlapping();

// Mbunie hub: send queued events to Mbunie AI / MChat / VPN (retries with backoff).
Schedule::command('hub:deliver')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => \App\Models\HubSsoCode::where('expires_at', '<', now()->subDay())->delete())
    ->daily()->name('hub:prune-sso-codes');

// Security: look for web shells, miners, changed code, new SSH keys / cron jobs /
// admins and leaked secrets on every site of the hosting account. New problems
// are emailed at once; the daily run also sends a summary (even when all is clean).
Schedule::command('security:scan --quick')->hourlyAt(17)->withoutOverlapping(50)->runInBackground();
Schedule::command('security:scan --report')->dailyAt('04:30')->withoutOverlapping(120)->runInBackground();

// Digital Marketing: scheduled posts not marked published in time become Failed with a critical alert.
\Illuminate\Support\Facades\Artisan::command('digital:publish-due', function (\App\Digital\Services\PostService $posts) {
    $this->info($posts->processDue().' overdue post(s) marked failed.');
})->purpose('Flag overdue scheduled Digital Marketing posts');
Schedule::command('digital:publish-due')->everyFifteenMinutes();
