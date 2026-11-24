<?php

use App\Digital\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

/*
| MbunieHub Digital Marketing (standalone local build). Every route is behind dm.auth
| (digital.access) and dm.can checks; scope rules are enforced in services and controllers.
*/


Route::middleware(['auth', 'verified', 'dm.auth', \App\Digital\Http\Middleware\SetLocale::class, 'ui.translate'])->prefix('digital')->name('dm.')->group(function () {
    // Passcode for admins. Reachable before the unlock, but only with Digital Marketing access.
    Route::get('passcode', [C\PasscodeController::class, 'show'])->name('passcode');
    Route::post('passcode', [C\PasscodeController::class, 'verify'])->middleware('throttle:20,1')->name('passcode.verify');
    Route::post('passcode/save', [C\PasscodeController::class, 'save'])->middleware('throttle:10,1')->name('passcode.save');
    Route::post('passcode/reset/{user}', [C\PasscodeController::class, 'reset'])->whereNumber('user')->name('passcode.reset');
    Route::post('lock', [C\PasscodeController::class, 'lock'])->name('lock');
});

Route::middleware(['auth', 'verified', 'dm.auth', 'dm.unlocked', \App\Digital\Http\Middleware\SetLocale::class, 'ui.translate'])->prefix('digital')->name('dm.')->group(function () {
    // Shell and navbar
    Route::get('/', [C\CoreController::class, 'dashboard'])->name('dashboard');
    Route::get('dashboard/export', [C\CoreController::class, 'export'])->middleware('dm.can:digital.reports')->name('dashboard.export');
    Route::get('search', [C\CoreController::class, 'search'])->name('search');
    Route::get('help', [C\CoreController::class, 'help'])->name('help');
    Route::get('profile', [C\CoreController::class, 'profile'])->name('profile');
    Route::put('profile/password', [C\CoreController::class, 'password'])->name('profile.password');
    Route::post('locale', [C\CoreController::class, 'locale'])->name('locale');

    // 02 Social media accounts
    Route::get('channels', [C\ContentController::class, 'channels'])->name('channels.index');
    Route::middleware('dm.can:digital.channels')->group(function () {
        Route::post('channels', [C\ContentController::class, 'saveChannel'])->name('channels.store');
        Route::put('channels/{channel}', [C\ContentController::class, 'saveChannel'])->name('channels.update');
        Route::post('channels/{channel}/status', [C\ContentController::class, 'channelStatus'])->name('channels.status');
        Route::post('channels/{channel}/access', [C\ContentController::class, 'channelAccess'])->name('channels.access');
    });

    // 03 Calendar, 04 Studio, 05 Posts, 12 Approvals
    Route::middleware('dm.can:digital.content.create')->group(function () {
        Route::get('calendar', [C\ContentController::class, 'calendar'])->name('calendar');
        Route::get('calendar/export.ics', [C\ContentController::class, 'ics'])->name('calendar.ics');
        Route::get('studio', [C\ContentController::class, 'studio'])->name('studio.index');
        Route::post('studio', [C\ContentController::class, 'saveContent'])->name('studio.store');
        Route::get('studio/{item}', [C\ContentController::class, 'showContent'])->name('studio.show');
        Route::put('studio/{item}', [C\ContentController::class, 'saveContent'])->name('studio.update');
        Route::post('studio/{item}/submit', [C\ContentController::class, 'submitContent'])->name('studio.submit');
        Route::get('posts', [C\ContentController::class, 'posts'])->name('posts.index');
        Route::get('posts/new', [C\ContentController::class, 'createPost'])->name('posts.create');
        Route::post('posts', [C\ContentController::class, 'storePost'])->name('posts.store');
        Route::get('posts/{post}', [C\ContentController::class, 'showPost'])->whereNumber('post')->name('posts.show');
        Route::get('posts/{post}/edit', [C\ContentController::class, 'editPost'])->name('posts.edit');
        Route::put('posts/{post}', [C\ContentController::class, 'updatePost'])->name('posts.update');
        Route::post('posts/{post}/submit', [C\ContentController::class, 'submitPost'])->name('posts.submit');
        Route::post('posts/{post}/duplicate', [C\ContentController::class, 'duplicatePost'])->name('posts.duplicate');
        Route::get('approvals', [C\ContentController::class, 'approvals'])->name('approvals.index');
        Route::post('approvals/{approval}/decide', [C\ContentController::class, 'decide'])->name('approvals.decide');
    });
    Route::middleware('dm.can:digital.publish')->group(function () {
        Route::post('posts/{post}/schedule', [C\ContentController::class, 'schedulePost'])->name('posts.schedule');
        Route::post('posts/{post}/publish', [C\ContentController::class, 'publishPost'])->name('posts.publish');
        Route::post('posts/{post}/fail', [C\ContentController::class, 'failPost'])->name('posts.fail');
        Route::post('posts/{post}/archive', [C\ContentController::class, 'archivePost'])->name('posts.archive');
        Route::post('calendar/events', [C\ContentController::class, 'storeEvent'])->name('calendar.events');
    });

    // 06 Campaigns, 07 Budgets & spend
    Route::get('campaigns', [C\GrowthController::class, 'campaigns'])->name('campaigns.index');
    Route::get('campaigns/compare', [C\GrowthController::class, 'compare'])->name('campaigns.compare');
    Route::get('campaigns/{campaign}', [C\GrowthController::class, 'showCampaign'])->whereNumber('campaign')->name('campaigns.show');
    Route::middleware('dm.can:digital.campaigns.draft')->group(function () {
        Route::post('campaigns', [C\GrowthController::class, 'saveCampaign'])->name('campaigns.store');
        Route::put('campaigns/{campaign}', [C\GrowthController::class, 'saveCampaign'])->name('campaigns.update');
        Route::post('campaigns/{campaign}/activate', [C\GrowthController::class, 'activate'])->name('campaigns.activate');
        Route::post('campaigns/{campaign}/duplicate', [C\GrowthController::class, 'duplicate'])->name('campaigns.duplicate');
    });
    Route::post('campaigns/{campaign}/status', [C\GrowthController::class, 'campaignStatus'])->middleware('dm.can:digital.campaigns.manage')->name('campaigns.status');
    Route::middleware('dm.can:digital.spend|digital.budget')->group(function () {
        Route::get('budgets', [C\GrowthController::class, 'budgets'])->name('budgets.index');
        Route::get('budgets/export', [C\GrowthController::class, 'exportBudgets'])->name('budgets.export');
    });
    Route::middleware('dm.can:digital.spend')->group(function () {
        Route::post('budgets/lines', [C\GrowthController::class, 'planLine'])->name('budgets.lines');
        Route::post('spend', [C\GrowthController::class, 'recordSpend'])->name('spend.store');
        Route::post('spend/{spend}/reconcile', [C\GrowthController::class, 'reconcile'])->name('spend.reconcile');
    });
    Route::middleware('dm.can:digital.budget')->group(function () {
        Route::post('budget-requests', [C\GrowthController::class, 'storeRequest'])->name('requests.store');
        Route::post('budget-requests/{budgetRequest}/send', [C\GrowthController::class, 'sendRequest'])->name('requests.send');
        Route::post('budget-requests/{budgetRequest}/refresh', [C\GrowthController::class, 'refreshRequest'])->name('requests.refresh');
        Route::post('vendor-bills', [C\GrowthController::class, 'storeBill'])->name('bills.store');
        Route::post('vendor-bills/{bill}/send', [C\GrowthController::class, 'sendBill'])->name('bills.send');
    });

    // 08 Audience & community, 09 Leads
    Route::middleware('dm.can:digital.community')->group(function () {
        Route::get('community', [C\AudienceController::class, 'community'])->name('community.index');
        Route::post('community', [C\AudienceController::class, 'logConversation'])->name('community.store');
        Route::post('community/{conversation}/assign', [C\AudienceController::class, 'assign'])->name('community.assign');
        Route::post('community/{conversation}/reply', [C\AudienceController::class, 'reply'])->name('community.reply');
        Route::post('community/{conversation}/tag', [C\AudienceController::class, 'tag'])->name('community.tag');
        Route::post('community/{conversation}/escalate', [C\AudienceController::class, 'escalate'])->name('community.escalate');
        Route::post('community/{conversation}/resolve', [C\AudienceController::class, 'resolve'])->name('community.resolve');
    });
    Route::middleware('dm.can:digital.leads')->group(function () {
        Route::get('leads', [C\AudienceController::class, 'leads'])->name('leads.index');
        Route::post('leads', [C\AudienceController::class, 'storeLead'])->name('leads.store');
        Route::get('leads/{lead}', [C\AudienceController::class, 'showLead'])->whereNumber('lead')->name('leads.show');
        Route::post('leads/{lead}/stage', [C\AudienceController::class, 'stage'])->name('leads.stage');
        Route::post('leads/{lead}/follow-up', [C\AudienceController::class, 'followUp'])->name('leads.follow');
        Route::post('leads/{lead}/assign', [C\AudienceController::class, 'assignLead'])->name('leads.assign');
    });
    Route::middleware('dm.can:digital.leads.export')->group(function () {
        Route::get('leads/export', [C\AudienceController::class, 'exportLeads'])->name('leads.export');
        Route::post('leads/{lead}/anonymise', [C\AudienceController::class, 'anonymise'])->name('leads.anonymise');
    });

    // 10 Analytics, 13 Reports
    Route::get('analytics', [C\InsightController::class, 'analytics'])->name('analytics');
    Route::get('analytics/export', [C\InsightController::class, 'exportAnalytics'])->middleware('dm.can:digital.reports')->name('analytics.export');
    Route::middleware('dm.can:digital.content.create')->group(function () {
        Route::post('analytics/metrics', [C\InsightController::class, 'storeMetric'])->name('analytics.metrics');
        Route::post('analytics/import', [C\InsightController::class, 'importMetrics'])->name('analytics.import');
    });
    Route::middleware('dm.can:digital.reports')->group(function () {
        Route::get('reports', [C\InsightController::class, 'reports'])->name('reports.index');
        Route::get('reports/view', [C\InsightController::class, 'viewReport'])->name('reports.view');
        Route::get('reports/download/{format}', [C\InsightController::class, 'downloadReport'])->whereIn('format', ['csv', 'pdf'])->name('reports.download');
        Route::post('reports/templates', [C\InsightController::class, 'saveTemplate'])->name('reports.templates');
    });

    // 11 Tasks, 14 Assets, 15 Notifications, 16 Settings
    Route::middleware('dm.can:digital.content.create')->group(function () {
        Route::get('tasks', [C\OpsController::class, 'tasks'])->name('tasks.index');
        Route::post('tasks', [C\OpsController::class, 'storeTask'])->name('tasks.store');
        Route::post('tasks/{task}/status', [C\OpsController::class, 'taskStatus'])->name('tasks.status');
        Route::post('tasks/{task}/comment', [C\OpsController::class, 'taskComment'])->name('tasks.comment');
        Route::post('tasks/{task}/check', [C\OpsController::class, 'taskCheck'])->name('tasks.check');
        Route::post('assets', [C\OpsController::class, 'storeAsset'])->name('assets.store');
        Route::post('assets/{asset}/version', [C\OpsController::class, 'assetVersion'])->name('assets.version');
        Route::post('assets/{asset}/tags', [C\OpsController::class, 'assetTags'])->name('assets.tags');
        Route::post('assets/{asset}/archive', [C\OpsController::class, 'archiveAsset'])->name('assets.archive');
    });
    Route::get('assets', [C\OpsController::class, 'assets'])->name('assets.index');
    Route::get('assets/{asset}/file', [C\OpsController::class, 'assetFile'])->name('assets.file');
    Route::get('notifications', [C\OpsController::class, 'notifications'])->name('notifications');
    Route::get('notifications/{id}/open', [C\OpsController::class, 'openNotification'])->whereNumber('id')->name('notifications.open');
    Route::post('notifications/read-all', [C\OpsController::class, 'readAll'])->name('notifications.read');
    Route::post('notifications/prefs', [C\OpsController::class, 'prefs'])->name('notifications.prefs');
    Route::middleware('dm.can:digital.settings')->group(function () {
        Route::get('settings', [C\OpsController::class, 'settings'])->name('settings.index');
        Route::put('settings/rules', [C\OpsController::class, 'saveRules'])->name('settings.rules');
        Route::post('settings/finance-test', [C\OpsController::class, 'financeTest'])->name('settings.finance');
        Route::get('settings/audit/export', [C\OpsController::class, 'exportAudit'])->name('settings.audit.export');
    });
    Route::put('settings/users/{user}', [C\OpsController::class, 'role'])->middleware('dm.can:digital.team')->name('settings.role');
});
