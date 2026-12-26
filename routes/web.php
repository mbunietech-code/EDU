<?php

use App\Http\Controllers\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AiAssistantController;
use App\Http\Controllers\Admin\ChatController as AdminChatController;
use App\Http\Controllers\Admin\ContactMessageController as AdminContactMessageController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DatabaseController;
use App\Http\Controllers\Admin\DeletedRecordController;
use App\Http\Controllers\Admin\ErrorLogController;
use App\Http\Controllers\Admin\TeamController as AdminTeamController;
use App\Http\Controllers\Admin\FinanceController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\OptimizationController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PaymentMethodController as AdminPaymentMethodController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ScholarshipController as AdminScholarshipController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Admin\ToolController as AdminToolController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Public\AboutController;
use App\Http\Controllers\Public\ContactController;
use App\Http\Controllers\Public\FaqController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\ProductController as PublicProductController;
use App\Http\Controllers\Public\ScholarshipController as PublicScholarshipController;
use App\Http\Controllers\User\DashboardController;
use App\Http\Controllers\User\ChatController as UserChatController;
use App\Http\Controllers\User\NotificationController as UserNotificationController;
use App\Http\Controllers\User\OrderController;
use App\Http\Controllers\User\PaymentController as UserPaymentController;
use App\Http\Controllers\User\ProfileController;
use App\Http\Controllers\User\SubscriptionController;
use App\Http\Controllers\User\ToolController as UserToolController;
use App\Http\Controllers\User\ToolOrderController;

use Illuminate\Support\Facades\Route;

Route::get('/up', function () {
    return response('ok');
});

// "Login with MbunieHub": EDU is the identity provider for Mbunie AI / MChat / VPN.
Route::get('/sso/authorize', [\App\Http\Controllers\SsoController::class, 'login'])
    ->middleware(['auth', 'verified', 'throttle:30,1'])->name('sso.authorize');

// "Sign in with MbunieEduHub" on the MbunieTech website (mt.co.tz).
Route::get('/sso/launch', [\App\Http\Controllers\MbunieTechSsoController::class, 'launch'])
    ->middleware(['auth', 'verified', 'throttle:30,1'])->name('sso.launch');
Route::get('/sso/logout', [\App\Http\Controllers\MbunieTechSsoController::class, 'logout'])
    ->middleware('throttle:30,1')->name('sso.logout');

Route::get('/', [HomeController::class, 'index'])->name('public.home');
// Small face photos for testimonials and Best-of spotlights (kept on the private disk).
Route::get('/media/testimonials/{testimonial}', [\App\Http\Controllers\Public\MediaController::class, 'testimonial'])
    ->whereNumber('testimonial')->middleware('throttle:120,1')->name('public.media.testimonial');
Route::get('/media/avatars/{user}', [\App\Http\Controllers\Public\MediaController::class, 'avatar'])
    ->middleware(['auth', 'throttle:240,1'])->whereNumber('user')->name('public.media.avatar');
Route::get('/media/spotlights/{spotlight}', [\App\Http\Controllers\Public\MediaController::class, 'spotlight'])
    ->whereNumber('spotlight')->middleware('throttle:120,1')->name('public.media.spotlight');

// The unsubscribe link of a bulk email (signed per person).
Route::match(['get', 'post'], '/email/unsubscribe/{user}', \App\Http\Controllers\BulkEmailUnsubscribeController::class)
    ->whereNumber('user')->middleware(['signed', 'throttle:20,1'])->name('bulkmail.unsubscribe');

// Counted MHub app download: records it for Reports -> Analytics, then
// redirects to the file / store link from Settings -> App downloads.
Route::get('/app/download/{platform}', [\App\Http\Controllers\AppDownloadController::class, 'download'])
    ->whereIn('platform', array_keys(\App\Support\AppDownloads::PLATFORMS))
    ->middleware('throttle:30,1')
    ->name('app.download');

// Signed, session-independent receipt link — used by the mobile app (which
// has no web session/cookie), generated server-side by the API layer only
// after it has verified the caller may see the order.
Route::get('/signed/orders/{order}/receipt', [ReceiptController::class, 'signedShow'])
    ->middleware('signed')
    ->name('signed.orders.receipt');
Route::get('/signed/orders/{order}/download-software', [\App\Http\Controllers\SignedDownloadController::class, 'software'])
    ->middleware('signed')
    ->name('signed.orders.download-software');
Route::get('/signed/orders/{order}/download-tool', [\App\Http\Controllers\SignedDownloadController::class, 'tool'])
    ->middleware('signed')
    ->name('signed.orders.download-tool');
// Research request files for the app: the API checks ownership, then hands out a 5-minute signed link.
Route::get('/signed/research-requests/files/{file}', [\App\Http\Controllers\Api\ResearchRequestController::class, 'signedFile'])
    ->whereNumber('file')
    ->middleware(['signed', 'throttle:30,1'])
    ->name('signed.research-requests.file');
// Return pages for card / PayPal payments started in the app (opened in the
// phone's browser, no web login): found by the payment's random reference.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/pay/return/{reference}', [\App\Http\Controllers\GatewayReturnController::class, 'return'])->name('payments.gateway.return');
    Route::get('/pay/cancel/{reference}', [\App\Http\Controllers\GatewayReturnController::class, 'cancel'])->name('payments.gateway.cancel');
});
Route::get('/ticker/feed', [\App\Http\Controllers\Public\TickerController::class, 'feed'])->name('public.ticker.feed');
Route::get('/about', [AboutController::class, 'index'])->name('public.about');
Route::get('/faq', [FaqController::class, 'index'])->name('public.faq');
Route::get('/contact', [ContactController::class, 'index'])->name('public.contact');
Route::post('/contact', [ContactController::class, 'store'])->name('public.contact.store');
// Call devices: a support admin's computer woken by Web Push asks what is ringing (public/call-sw.js).
// No session or CSRF token: the push endpoint in the body identifies the device.
Route::post('/call-devices/check', \App\Http\Controllers\CallDeviceCheckController::class)
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->middleware('throttle:30,1')->name('call-devices.check');

// Website chatbot widget (public pages). Provider calls happen server-side only.
Route::get('/chatbot/history', [\App\Http\Controllers\Public\ChatbotController::class, 'history'])->middleware('throttle:30,1')->name('public.chatbot.history');
Route::post('/chatbot/message', [\App\Http\Controllers\Public\ChatbotController::class, 'send'])->middleware('throttle:chatbot')->name('public.chatbot.send');
Route::view('/terms', 'public.legal.terms')->name('public.terms');
Route::view('/privacy', 'public.legal.privacy')->name('public.privacy');
Route::view('/account/delete', 'public.legal.account-deletion')->name('public.account-deletion');

// One language choice (English / Kiswahili) for the whole site — public pages,
// the customer dashboard and the admin console. Stored in the session.
Route::post('/locale', \App\Http\Controllers\UiLocaleController::class)->name('ui.locale');

Route::get('/scholarships', [PublicScholarshipController::class, 'index'])->name('public.scholarships.index');
Route::get('/scholarships/{scholarship:slug}', [PublicScholarshipController::class, 'show'])->name('public.scholarships.show');

// Research library — public teaser view (reading requires sign-in)
Route::get('/research', [\App\Http\Controllers\Public\ResearchController::class, 'index'])->name('research.index');
Route::get('/research/c/{category:slug}', [\App\Http\Controllers\Public\ResearchController::class, 'category'])->name('research.category');
Route::get('/research/{research:slug}', [\App\Http\Controllers\Public\ResearchController::class, 'show'])->name('research.show');

Route::middleware(['auth', 'verified'])->group(function () {
    // The page's "I am still here" signal for the 10-minute idle sign-out.
    Route::post('session/ping', fn () => response()->json(['ok' => true]))->name('session.ping');
    // Asked by a quiet tab before it gives up, because another tab may be in use. Never counts as activity.
    Route::get('session/idle', fn (\Illuminate\Http\Request $request) => response()->json(['left' => \App\Http\Middleware\IdleLogout::secondsLeft($request)]))->name('session.idle');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/ai-tools', [PublicProductController::class, 'index'])->name('public.products.index');
    Route::get('/ai-tools/{product:slug}', [PublicProductController::class, 'show'])->name('public.products.show');

    Route::get('/research-tools', [UserToolController::class, 'index'])->name('user.tools.index');
    Route::get('/research-tools/{tool:slug}', [UserToolController::class, 'show'])->name('user.tools.show');
    Route::get('/research-tools/{tool:slug}/order', [ToolOrderController::class, 'create'])->name('user.tool-orders.create');
    Route::post('/tool-orders', [ToolOrderController::class, 'store'])->name('user.tool-orders.store');

    Route::get('/products/{product:slug}/order', [OrderController::class, 'create'])->name('user.orders.create');
    Route::get('/products/{product:slug}/order/{plan}', [OrderController::class, 'create'])->name('user.orders.create.plan');
    Route::post('/orders', [OrderController::class, 'store'])->name('user.orders.store');

    Route::get('/my-orders', [OrderController::class, 'index'])->name('user.orders.index');
    Route::get('/my-orders/{order}', [OrderController::class, 'show'])->name('user.orders.show');
    Route::post('/my-orders/{order}/cancel', [OrderController::class, 'cancel'])->name('user.orders.cancel');
    Route::post('/my-orders/{order}/renew', [OrderController::class, 'renew'])->middleware('throttle:10,1')->name('user.orders.renew');
    Route::get('/my-orders/{order}/download-software', [OrderController::class, 'downloadSoftware'])->name('user.orders.download-software');
    Route::get('/my-orders/{order}/download-tool', [ToolOrderController::class, 'download'])->name('user.orders.download-tool');
    Route::get('/my-orders/{order}/receipt', [ReceiptController::class, 'userShow'])->name('user.orders.receipt');

    Route::get('/payments', [UserPaymentController::class, 'index'])->name('user.payments.index');
    Route::get('/payments/{payment}', [UserPaymentController::class, 'show'])->name('user.payments.show');
    Route::get('/payments/{payment}/proof/{proof}', [UserPaymentController::class, 'showProof'])->name('user.payments.proof');
    Route::get('/orders/{order}/pay', [UserPaymentController::class, 'create'])->name('user.payments.create');
    Route::post('/orders/{order}/pay', [UserPaymentController::class, 'store'])->name('user.payments.store');
    Route::post('/orders/{order}/pay/mobile', [\App\Http\Controllers\User\MobilePaymentController::class, 'store'])
        ->middleware('throttle:6,1,pay-mobile')->name('user.payments.mobile.store');
    Route::get('/orders/{order}/pay/mobile/{gatewayPayment}', [\App\Http\Controllers\User\MobilePaymentController::class, 'show'])->name('user.payments.mobile.show');
    Route::get('/orders/{order}/pay/mobile/{gatewayPayment}/status', [\App\Http\Controllers\User\MobilePaymentController::class, 'status'])
        ->middleware('throttle:60,1,pay-status')->name('user.payments.mobile.status');
    Route::post('/orders/{order}/pay/channel', [\App\Http\Controllers\User\ChannelPaymentController::class, 'store'])
        ->middleware('throttle:6,1,pay-channel')->name('user.payments.channel.store');
    Route::post('/orders/{order}/pay/card', [\App\Http\Controllers\User\CardPaymentController::class, 'store'])
        ->middleware('throttle:6,1,pay-card')->name('user.payments.card.store');
    Route::post('/orders/{order}/pay/paypal', [\App\Http\Controllers\User\PayPalPaymentController::class, 'start'])
        ->middleware('throttle:6,1,pay-paypal')->name('user.payments.paypal.start');
    Route::get('/orders/{order}/pay/paypal/return', [\App\Http\Controllers\User\PayPalPaymentController::class, 'return'])->name('user.payments.paypal.return');
    Route::get('/orders/{order}/pay/paypal/cancel', [\App\Http\Controllers\User\PayPalPaymentController::class, 'cancel'])->name('user.payments.paypal.cancel');

    // A call from staff to this customer (the popup on the customer's pages polls this).
    Route::get('/support-call', [\App\Http\Controllers\SupportCallController::class, 'ringing'])->middleware('throttle:60,1')->name('user.support-call.ringing');
    Route::post('/support-call/stop', [\App\Http\Controllers\SupportCallController::class, 'stop'])->middleware('throttle:30,1')->name('user.support-call.stop');

    // Video help: ring every support admin until one answers, then meet in the support live room.
    Route::get('/video-help', [\App\Http\Controllers\User\VideoHelpController::class, 'index'])->name('user.video-help.index');
    Route::post('/video-help', [\App\Http\Controllers\User\VideoHelpController::class, 'store'])->middleware('throttle:6,1')->name('user.video-help.store');
    Route::get('/video-help/{videoHelpRequest}/status', [\App\Http\Controllers\User\VideoHelpController::class, 'status'])
        ->whereNumber('videoHelpRequest')->middleware('throttle:120,1')->name('user.video-help.status');
    Route::post('/video-help/{videoHelpRequest}/cancel', [\App\Http\Controllers\User\VideoHelpController::class, 'cancel'])
        ->whereNumber('videoHelpRequest')->middleware('throttle:20,1')->name('user.video-help.cancel');

    // My story: the customer's testimonial for the home page (shown after an admin approves it).
    // Feedback: a customer reports a problem or an idea; the team reads it in admin.
    Route::get('/feedback', [\App\Http\Controllers\User\FeedbackController::class, 'create'])->name('user.feedback.create');
    Route::post('/feedback', [\App\Http\Controllers\User\FeedbackController::class, 'store'])->middleware('throttle:10,10')->name('user.feedback.store');
    Route::get('/my-story', [\App\Http\Controllers\User\TestimonialController::class, 'show'])->name('user.testimonial.show');
    Route::post('/my-story', [\App\Http\Controllers\User\TestimonialController::class, 'store'])->middleware('throttle:10,1')->name('user.testimonial.store');

    // Research work requests: the customer orders research work and follows it to delivery (own requests only).
    // Secure view-only reader: watermarked pages, no download until the work is complete, notes pinned on pages.
    Route::controller(\App\Http\Controllers\User\ResearchFileViewerController::class)
        ->prefix('research-requests')->name('user.research-requests.')
        ->whereNumber(['researchRequest', 'file', 'annotation'])
        ->group(function () {
            Route::get('/{researchRequest}/files/{file}/view', 'show')->middleware('throttle:research-viewer')->name('viewer');
            Route::get('/{researchRequest}/files/{file}/stream', 'stream')->middleware('throttle:research-viewer-stream')->name('viewer.stream');
            Route::post('/{researchRequest}/files/{file}/event', 'event')->middleware('throttle:research-viewer')->name('viewer.event');
            Route::get('/{researchRequest}/files/{file}/notes', 'annotations')->middleware('throttle:research-viewer')->name('viewer.notes');
            Route::post('/{researchRequest}/files/{file}/notes', 'storeAnnotation')->middleware('throttle:research-viewer')->name('viewer.notes.store');
            Route::delete('/{researchRequest}/files/{file}/notes/{annotation}', 'destroyAnnotation')->middleware('throttle:research-viewer')->name('viewer.notes.destroy');
            Route::post('/{researchRequest}/notes/send', 'sendAnnotations')->middleware('throttle:research-viewer-send')->name('viewer.notes.send');
        });

    Route::controller(\App\Http\Controllers\User\ResearchRequestController::class)
        ->prefix('research-requests')->name('user.research-requests.')
        ->whereNumber(['researchRequest', 'file', 'message'])
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::get('/{researchRequest}', 'show')->name('show');
            Route::post('/{researchRequest}/messages', 'message')->middleware('throttle:30,1')->name('message');
            Route::put('/{researchRequest}/messages/{message}', 'updateMessage')->middleware('throttle:30,1')->name('message.update');
            Route::delete('/{researchRequest}/messages/{message}', 'destroyMessage')->middleware('throttle:30,1')->name('message.destroy');
            Route::post('/{researchRequest}/quote/accept', 'acceptQuote')->middleware('throttle:10,1')->name('quote.accept');
            Route::post('/{researchRequest}/quote/decline', 'declineQuote')->middleware('throttle:10,1')->name('quote.decline');
            Route::post('/{researchRequest}/quote/counter', 'counterQuote')->middleware('throttle:10,1')->name('quote.counter');
            Route::post('/{researchRequest}/revision', 'revision')->middleware('throttle:10,1')->name('revision');
            Route::post('/{researchRequest}/complete', 'complete')->middleware('throttle:10,1')->name('complete');
            Route::post('/{researchRequest}/cancel', 'cancel')->middleware('throttle:10,1')->name('cancel');
            Route::get('/{researchRequest}/files/{file}', 'file')->name('file');
        });

    Route::get('/messages-bell', \App\Http\Controllers\MessageBellController::class)->middleware('throttle:100,1')->name('messages.bell');
    Route::get('/messages', [UserChatController::class, 'index'])->name('user.chat.index');
    Route::get('/messages/{conversation}', [UserChatController::class, 'show'])->name('user.chat.show');
    Route::get('/messages/{conversation}/fetch', [UserChatController::class, 'fetch'])->name('user.chat.fetch');
    Route::post('/messages/{conversation}', [UserChatController::class, 'store'])->name('user.chat.store');
    Route::put('/messages/{conversation}/{message}', [UserChatController::class, 'update'])->name('user.chat.update');
    Route::delete('/messages/{conversation}/{message}', [UserChatController::class, 'destroy'])->name('user.chat.destroy');
    Route::get('/messages/{conversation}/file/{message}', [UserChatController::class, 'attachment'])->name('user.chat.attachment');

    // Remote support: the customer opens the one-time link, allows control, or ends it.
    Route::get('/remote-support/{token}', [\App\Http\Controllers\RemoteSupportController::class, 'show'])
        ->middleware('throttle:60,1')->name('remote-support.show');
    Route::post('/remote-support/{token}/allow', [\App\Http\Controllers\RemoteSupportController::class, 'allow'])
        ->middleware('throttle:10,1')->name('remote-support.allow');
    Route::post('/remote-support/{token}/end', [\App\Http\Controllers\RemoteSupportController::class, 'endByCustomer'])
        ->middleware('throttle:10,1')->name('remote-support.end');

    Route::get('/my-subscriptions', [SubscriptionController::class, 'index'])->name('user.subscriptions.index');
    Route::get('/my-subscriptions/{subscription}', [SubscriptionController::class, 'show'])->name('user.subscriptions.show');

    Route::get('/notifications', [UserNotificationController::class, 'index'])->name('user.notifications.index');
    Route::get('/notifications/{notification}/open', [UserNotificationController::class, 'open'])->name('user.notifications.open');
    Route::post('/notifications/mark-all-read', [UserNotificationController::class, 'markAllAsRead'])->name('user.notifications.mark-all-read');
    Route::post('/notifications/{notification}/read', [UserNotificationController::class, 'markAsRead'])->name('user.notifications.mark-read');
    Route::delete('/notifications', [UserNotificationController::class, 'destroyAll'])->name('user.notifications.destroy-all');
    Route::delete('/notifications/{notification}', [UserNotificationController::class, 'destroy'])->name('user.notifications.destroy');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('user.profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('user.profile.update');
Route::patch('/profile/hr', [ProfileController::class, 'updateHr'])->name('user.profile.hr');
    Route::patch('/profile/password', [ProfileController::class, 'updatePassword'])->name('user.profile.password');
    // Settings live on the profile page now; old links still land there.
    Route::redirect('/settings', '/profile')->name('user.settings');
    Route::patch('/settings/email', [ProfileController::class, 'updateEmail'])->middleware('throttle:10,1')->name('user.settings.email');

    // --- Research library — the signed-in reading experience ---------
    Route::get('/library', [\App\Http\Controllers\Research\LibraryController::class, 'index'])->name('library.index');
    Route::get('/library/c/{category:slug}', [\App\Http\Controllers\Research\LibraryController::class, 'category'])->name('library.category');
    Route::get('/library/{research:slug}', [\App\Http\Controllers\Research\LibraryController::class, 'show'])->name('library.show');
    Route::get('/library/{research:slug}/read/{chapter}', [\App\Http\Controllers\Research\LibraryController::class, 'read'])->name('library.read');
    Route::post('/library/{research:slug}/progress', [\App\Http\Controllers\Research\LibraryController::class, 'markSection'])->name('library.progress');

    // --- Research & Consultancy — contributor portal -----------------
    Route::middleware('research.contribute')->group(function () {
        Route::get('/my-research', [\App\Http\Controllers\Research\ContributorController::class, 'index'])->name('research.contributor.index');
        Route::get('/my-research/create', [\App\Http\Controllers\Research\ContributorController::class, 'create'])->name('research.contributor.create');
        Route::post('/my-research', [\App\Http\Controllers\Research\ContributorController::class, 'store'])->name('research.contributor.store');
        Route::get('/my-research/{research}/edit', [\App\Http\Controllers\Research\ContributorController::class, 'edit'])->name('research.contributor.edit');
        // Links in review notifications and emails already sent point here.
        Route::get('/my-research/{research}', fn (string $research) => redirect()->route('research.contributor.edit', $research))->whereNumber('research');
        Route::put('/my-research/{research}', [\App\Http\Controllers\Research\ContributorController::class, 'update'])->name('research.contributor.update');
        Route::delete('/my-research/{research}', [\App\Http\Controllers\Research\ContributorController::class, 'destroy'])->name('research.contributor.destroy');
        Route::post('/my-research/{research}/submit', [\App\Http\Controllers\Research\ContributorController::class, 'submit'])->name('research.contributor.submit');
        Route::post('/my-research/{research}/import', [\App\Http\Controllers\Research\ContributorController::class, 'import'])->name('research.contributor.import');
        Route::post('/my-research/{research}/reorder', [\App\Http\Controllers\Research\ContributorController::class, 'reorder'])->name('research.contributor.reorder');

        Route::post('/my-research/{research}/chapters', [\App\Http\Controllers\Research\ContributorController::class, 'storeChapter'])->name('research.contributor.chapter.store');
        Route::put('/my-research/chapters/{chapter}', [\App\Http\Controllers\Research\ContributorController::class, 'updateChapter'])->name('research.contributor.chapter.update');
        Route::delete('/my-research/chapters/{chapter}', [\App\Http\Controllers\Research\ContributorController::class, 'destroyChapter'])->name('research.contributor.chapter.destroy');

        Route::post('/my-research/chapters/{chapter}/sections', [\App\Http\Controllers\Research\ContributorController::class, 'createSection'])->name('research.contributor.section.create');
        Route::get('/my-research/chapters/{chapter}/sections/{section}/edit', [\App\Http\Controllers\Research\ContributorController::class, 'editSection'])->name('research.contributor.section.edit');
        Route::put('/my-research/chapters/{chapter}/sections/{section}', [\App\Http\Controllers\Research\ContributorController::class, 'storeSection'])->name('research.contributor.section.update');
        Route::delete('/my-research/chapters/{chapter}/sections/{section}', [\App\Http\Controllers\Research\ContributorController::class, 'destroySection'])->name('research.contributor.section.destroy');
    });
});

Route::prefix('admin')
    ->middleware(['auth', 'verified', 'admin'])
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        // --- Calendar: events and reminders, private or shared with all admins ---
        Route::controller(\App\Http\Controllers\Admin\CalendarController::class)->prefix('calendar')->name('calendar.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
            Route::put('{event}', 'update')->whereNumber('event')->name('update');
            Route::delete('{event}', 'destroy')->whereNumber('event')->name('destroy');
        });

        // --- Sticky notes on the dashboard (every admin & helpdesk member) ---
        Route::controller(\App\Http\Controllers\Admin\StickyNoteController::class)->prefix('sticky-notes')->name('sticky-notes.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
            Route::put('{note}', 'update')->whereNumber('note')->name('update');
            Route::post('{note}/pin', 'pin')->whereNumber('note')->name('pin');
            Route::delete('{note}', 'destroy')->whereNumber('note')->name('destroy');
        });

        // --- Video help calls: rings on every admin page until one admin accepts ---
        Route::controller(\App\Http\Controllers\Admin\VideoHelpController::class)->prefix('video-help')->name('video-help.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/ringing', 'ringing')->middleware('throttle:150,1')->name('ringing');
            Route::post('/alerts/{notification}/dismiss', 'dismissAlert')->middleware('throttle:60,1')->name('alerts.dismiss');
            Route::post('{videoHelpRequest}/accept', 'accept')->whereNumber('videoHelpRequest')->middleware('throttle:30,1')->name('accept');
            Route::post('{videoHelpRequest}/decline', 'decline')->whereNumber('videoHelpRequest')->middleware('throttle:30,1')->name('decline');
        });
        // Computers / phones that ring for calls even when signed out.
        Route::controller(\App\Http\Controllers\Admin\CallDeviceController::class)->prefix('video-help/devices')->name('video-help.devices.')->group(function () {
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::post('{callDevice}/test', 'test')->whereNumber('callDevice')->middleware('throttle:10,1')->name('test');
            Route::delete('{callDevice}', 'destroy')->whereNumber('callDevice')->name('destroy');
        });

        // --- Password vault (vault.view + PIN; vault.manage to change) ------
        Route::middleware('can:vault.view')->prefix('vault')->name('vault.')->controller(\App\Http\Controllers\Admin\VaultController::class)->group(function () {
            Route::get('pin', 'pin')->name('pin');
            Route::post('pin', 'verify')->middleware('throttle:10,1,vault-pin')->name('pin.verify');
            Route::post('pin/set', 'setPin')->middleware('throttle:10,1,vault-pin-set')->name('pin.set');
            Route::post('lock', 'lock')->name('lock');
            Route::middleware('vault.unlocked')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('{entry}/reveal', 'reveal')->whereNumber('entry')->middleware('throttle:60,1,vault-reveal')->name('reveal');
                Route::middleware('can:vault.manage')->group(function () {
                    Route::post('/', 'store')->name('store');
                    Route::put('{entry}', 'update')->whereNumber('entry')->name('update');
                    Route::delete('{entry}', 'destroy')->whereNumber('entry')->name('destroy');
                });
            });
        });

        // --- Bulk email -----------------------------------------------------
        Route::controller(\App\Http\Controllers\Admin\BulkEmailController::class)->prefix('bulk-emails')->name('bulk-emails.')
            ->middleware('can:bulk_email.send')->whereNumber('bulkEmail')->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/create', 'create')->name('create');
                Route::post('/preview', 'preview')->middleware('throttle:30,1')->name('preview');
                // Opened by address (or reloaded) it has nothing to show without the form: back to the form.
                Route::get('/preview', fn () => redirect()->route('admin.bulk-emails.create'));
                Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
                Route::post('/', 'store')->middleware('throttle:5,1')->name('store');
                Route::get('/{bulkEmail}', 'show')->name('show');
                Route::post('/{bulkEmail}/cancel', 'cancel')->name('cancel');
                Route::post('/{bulkEmail}/resume', 'resume')->name('resume');
            });

        // --- Users --------------------------------------------------------
        Route::middleware('can:users.view')->group(function () {
            Route::resource('users', AdminUserController::class)->only(['index', 'show']);
        });
        Route::middleware('can:users.manage')->group(function () {
            Route::put('users/{user}', [AdminUserController::class, 'update'])->name('users.update');
            Route::post('users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
            Route::post('users/{user}/activate', [AdminUserController::class, 'activate'])->name('users.activate');
            Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/email', [AdminUserController::class, 'sendEmail'])->name('users.email');
        });

        // --- Company assets (what Mbunie pays for and when it ends) ---------
        Route::middleware('can:assets.view')->group(function () {
            $c = \App\Http\Controllers\Admin\CompanyAssetController::class;
            Route::get('assets', [$c, 'index'])->name('assets.index');
            Route::get('assets/create', [$c, 'create'])->name('assets.create');
            Route::post('assets', [$c, 'store'])->name('assets.store');
            Route::get('assets/{asset}/edit', [$c, 'edit'])->whereNumber('asset')->name('assets.edit');
            Route::put('assets/{asset}', [$c, 'update'])->whereNumber('asset')->name('assets.update');
            Route::post('assets/{asset}/renew', [$c, 'renew'])->whereNumber('asset')->name('assets.renew');
            Route::delete('assets/{asset}', [$c, 'destroy'])->whereNumber('asset')->name('assets.destroy');
        });

        // --- Team tasks (every admin: tasks they give or get) ---------------
        $tasks = \App\Http\Controllers\Admin\TaskController::class;
        Route::get('tasks', [$tasks, 'index'])->name('tasks.index');
        Route::get('tasks/create', [$tasks, 'create'])->name('tasks.create');
        Route::post('tasks', [$tasks, 'store'])->name('tasks.store');
        Route::get('tasks/{task}', [$tasks, 'show'])->whereNumber('task')->name('tasks.show');
        Route::get('tasks/{task}/edit', [$tasks, 'edit'])->whereNumber('task')->name('tasks.edit');
        Route::put('tasks/{task}', [$tasks, 'update'])->whereNumber('task')->name('tasks.update');
        Route::post('tasks/{task}/status', [$tasks, 'status'])->whereNumber('task')->name('tasks.status');
        Route::post('tasks/{task}/comments', [$tasks, 'comment'])->whereNumber('task')->middleware('throttle:30,1')->name('tasks.comment');
        Route::delete('tasks/{task}', [$tasks, 'destroy'])->whereNumber('task')->name('tasks.destroy');

        // --- Team (admins & permissions) — super admin only ---------------
        Route::middleware('can:team.manage')->group(function () {
            Route::get('team', [AdminTeamController::class, 'index'])->name('team.index');
            Route::get('team/create', [AdminTeamController::class, 'create'])->name('team.create');
            Route::post('team', [AdminTeamController::class, 'store'])->name('team.store');
            Route::get('team/{user}/edit', [AdminTeamController::class, 'edit'])->name('team.edit');
            Route::put('team/{user}', [AdminTeamController::class, 'update'])->name('team.update');
            Route::delete('team/{user}', [AdminTeamController::class, 'destroy'])->name('team.destroy');
        Route::post('team/{user}/unlink-hr', [AdminTeamController::class, 'unlinkHr'])->name('team.unlink-hr');
        });

        // --- Database (schema changes & backup) — super admin only -------
        Route::middleware('can:database.access')->group(function () {
            Route::get('database', [DatabaseController::class, 'index'])->name('database.index');
            Route::post('database/apply', [DatabaseController::class, 'apply'])->name('database.apply');
            Route::post('database/clear-caches', [DatabaseController::class, 'clearCaches'])->name('database.clear-caches');
            Route::get('database/backup', [DatabaseController::class, 'backup'])->name('database.backup');
        });

        // --- AI Database Optimization Agent — super admin only ------------
        Route::middleware('can:database.access')->prefix('optimization')->name('optimization.')->group(function () {
            Route::get('/', [OptimizationController::class, 'index'])->name('index');
            Route::post('scan', [OptimizationController::class, 'scan'])->name('scan');
            Route::post('{recommendation}/approve', [OptimizationController::class, 'approve'])->name('approve');
            Route::post('{recommendation}/reject', [OptimizationController::class, 'reject'])->name('reject');
            Route::post('{recommendation}/execute', [OptimizationController::class, 'execute'])->name('execute');
        });

        // --- Alert settings (email + SMS) — super admin only ---------------
        Route::middleware('can:database.access')->prefix('alerts')->name('alerts.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\AlertSettingsController::class, 'index'])->name('index');
            Route::put('/', [\App\Http\Controllers\Admin\AlertSettingsController::class, 'update'])->name('update');
            Route::post('test', [\App\Http\Controllers\Admin\AlertSettingsController::class, 'test'])->name('test');
        });

        // --- Mbunie VPN (vpn.mbuniehub.com) — super admin only ---------------
        Route::middleware('can:vpn.view')->prefix('vpn')->name('vpn.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\VpnController::class, 'index'])->name('index');
            Route::post('orders/{order}/retry', [\App\Http\Controllers\Admin\VpnController::class, 'retry'])->name('orders.retry');

            // Manage the VPN from here (customers, devices, payments, plans).
            Route::controller(\App\Http\Controllers\Admin\VpnManageController::class)->group(function () {
                Route::get('customers', 'customers')->name('customers');
                Route::get('customers/{id}', 'customer')->whereNumber('id')->name('customers.show');
                Route::get('devices', 'devices')->name('devices');
                Route::get('payments', 'payments')->name('payments');
                Route::get('payments/{id}/proof', 'proof')->whereNumber('id')->name('payments.proof');
                Route::get('plans', 'plans')->name('plans');

                Route::middleware('can:vpn.manage')->group(function () {
                    Route::post('customers/{id}/status', 'customerStatus')->whereNumber('id')->name('customers.status');
                    Route::post('customers/{id}/grant', 'grant')->whereNumber('id')->name('customers.grant');
                    Route::post('subscriptions/{id}/extend', 'extend')->whereNumber('id')->name('subscriptions.extend');
                    Route::post('subscriptions/{id}/suspend', 'suspend')->whereNumber('id')->name('subscriptions.suspend');
                    Route::post('subscriptions/{id}/restore', 'restore')->whereNumber('id')->name('subscriptions.restore');
                    Route::post('devices/{id}/remove', 'removeDevice')->whereNumber('id')->name('devices.remove');
                    Route::post('devices/{id}/allow', 'allowDevice')->whereNumber('id')->name('devices.allow');
                    Route::post('payments/{id}/approve', 'approve')->whereNumber('id')->name('payments.approve');
                    Route::post('payments/{id}/reject', 'reject')->whereNumber('id')->name('payments.reject');
                    Route::put('plans/{id}', 'updatePlan')->whereNumber('id')->name('plans.update');
                    Route::post('plans/sync', 'syncPlans')->name('plans.sync');
                });
            });
        });

        // --- AI Assistant chat (DeepSeek), super admin only --------------------------
        Route::middleware('can:ai.access')->prefix('ai-assistant')->name('ai-assistant.')->group(function () {
            Route::get('/', [AiAssistantController::class, 'index'])->name('index');
            Route::post('new', [AiAssistantController::class, 'newConversation'])->name('new');
            Route::get('settings', [AiAssistantController::class, 'settings'])->name('settings');
            Route::put('settings', [AiAssistantController::class, 'updateSettings'])->name('settings.update');
            Route::post('settings/test', [AiAssistantController::class, 'testKey'])->middleware('throttle:10,1')->name('settings.test');
            // Replies: run = generate (long request), show = poll while it streams, stop = cut it off.
            Route::post('messages/{message}/run', [AiAssistantController::class, 'run'])->whereNumber('message')->middleware('throttle:40,1')->name('messages.run');
            Route::get('messages/{message}', [AiAssistantController::class, 'poll'])->whereNumber('message')->middleware('throttle:400,1')->name('messages.show');
            Route::post('messages/{message}/stop', [AiAssistantController::class, 'stop'])->whereNumber('message')->name('messages.stop');
            Route::get('{conversation}', [AiAssistantController::class, 'index'])->whereNumber('conversation')->name('show');
            Route::post('{conversation}/send', [AiAssistantController::class, 'send'])->whereNumber('conversation')->middleware('throttle:40,1')->name('send');
            Route::post('{conversation}/regenerate', [AiAssistantController::class, 'regenerate'])->whereNumber('conversation')->middleware('throttle:20,1')->name('regenerate');
            Route::patch('{conversation}', [AiAssistantController::class, 'rename'])->whereNumber('conversation')->name('rename');
            Route::delete('{conversation}', [AiAssistantController::class, 'destroy'])->whereNumber('conversation')->name('destroy');
        });

        // --- Catalogue --------------------------------------------------
        // One resource registration per model (correct route ordering);
        // per-action permissions via middlewareFor. These controllers have
        // no show() action, so 'show' is excluded everywhere.
        Route::resource('products', AdminProductController::class)
            ->except(['show'])
            ->middlewareFor('index', 'can:products.view')
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:products.manage');
        Route::post('software-files', [AdminProductController::class, 'uploadSoftwareFile'])
            ->middleware('can:products.manage')->name('software-files.store');
        // Large program files, in pieces: /admin/software-files/chunked and /admin/tool-files/chunked.
        foreach (['software-files' => 'products.manage', 'tool-files' => 'tools.manage'] as $files => $ability) {
            Route::prefix($files.'/chunked')->name($files.'.chunked.')->middleware('can:'.$ability)
                ->controller(\App\Http\Controllers\Admin\SoftwareUploadController::class)->group(function () {
                    Route::post('/', 'init')->name('init');
                    Route::post('{token}/chunk', 'chunk')->name('chunk');
                    Route::post('{token}/complete', 'complete')->name('complete');
                    Route::delete('{token}', 'abort')->name('abort');
                });
        }

        Route::resource('plans', AdminPlanController::class)
            ->except(['show'])
            ->middlewareFor('index', 'can:products.view')
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:products.manage');

        Route::resource('tools', AdminToolController::class)
            ->except(['show'])
            ->middlewareFor('index', 'can:tools.view')
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:tools.manage');
        Route::post('tool-files', [AdminToolController::class, 'uploadFile'])
            ->middleware('can:tools.manage')->name('tool-files.store');

        Route::resource('scholarships', AdminScholarshipController::class)
            ->except(['show'])
            ->middlewareFor('index', 'can:scholarships.view')
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:scholarships.manage');

        // --- Contact messages ------------------------------------------
        Route::middleware('can:contact_messages.view')->group(function () {
            Route::get('contact-messages', [AdminContactMessageController::class, 'index'])->name('contact-messages.index');
            Route::get('contact-messages/{contactMessage}', [AdminContactMessageController::class, 'show'])->name('contact-messages.show');
        });
        Route::middleware('can:contact_messages.manage')->group(function () {
            Route::delete('contact-messages/{contactMessage}', [AdminContactMessageController::class, 'destroy'])->name('contact-messages.destroy');
        });

        // --- Shared accounts -----------------------------------------
        // Before the resource, so "plans" is never read as an account id.
        Route::get('accounts/plans', [AdminAccountController::class, 'plans'])
            ->middleware('can:accounts.view')->name('accounts.plans');
        Route::post('accounts/bulk', [AdminAccountController::class, 'bulkStore'])
            ->middleware(['can:accounts.manage', 'throttle:20,1'])->name('accounts.bulk');
        Route::resource('accounts', AdminAccountController::class)
            ->middlewareFor(['index', 'show'], 'can:accounts.view')
            ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'can:accounts.manage');
        Route::post('accounts/{account}/decrypt', [AdminAccountController::class, 'decryptCredentials'])
            ->middleware('can:accounts.manage')->name('accounts.decrypt');

        // --- Orders ---------------------------------------------------
        Route::middleware('can:orders.view')->group(function () {
            Route::get('orders', [AdminOrderController::class, 'index'])->name('orders.index');
            Route::get('orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
            Route::get('orders/{order}/receipt', [ReceiptController::class, 'adminShow'])->name('orders.receipt');
        });
        Route::middleware('can:orders.manage')->group(function () {
            Route::get('orders/{order}/edit', [AdminOrderController::class, 'edit'])->name('orders.edit');
            Route::put('orders/{order}', [AdminOrderController::class, 'update'])->name('orders.update');
            Route::post('orders/{order}/reject', [AdminOrderController::class, 'reject'])->name('orders.reject');
            Route::delete('orders/{order}', [AdminOrderController::class, 'destroy'])->name('orders.destroy');
            Route::post('orders/{order}/reopen-access', [AdminOrderController::class, 'reopenAccess'])->name('orders.reopen-access');
        });

        // --- Payments -----------------------------------------------
        Route::middleware('can:payments.view')->group(function () {
            Route::get('payments', [AdminPaymentController::class, 'index'])->name('payments.index');
            Route::get('payments/{payment}', [AdminPaymentController::class, 'show'])->name('payments.show');
            Route::get('payments/{payment}/proof/{proof}', [AdminPaymentController::class, 'showProof'])->name('payments.proof');
        });
        Route::middleware('can:payments.manage')->group(function () {
            Route::post('payments/{payment}/approve', [AdminPaymentController::class, 'approve'])->name('payments.approve');
            Route::post('payments/{payment}/reject', [AdminPaymentController::class, 'reject'])->name('payments.reject');
        });

        Route::middleware('can:payment_methods.manage')->group(function () {
            Route::get('payment-methods', [AdminPaymentMethodController::class, 'index'])->name('payment-methods.index');
            Route::put('payment-methods/channels', [AdminPaymentMethodController::class, 'updateChannels'])->name('payment-methods.channels.update');
            Route::put('payment-methods/gateways/{gateway}', [AdminPaymentMethodController::class, 'updateGateway'])->name('payment-methods.gateways.update');
            Route::post('payment-methods/gateways/{gateway}/test', [AdminPaymentMethodController::class, 'testGateway'])->name('payment-methods.gateways.test');
            Route::post('payment-methods/callback-token', [AdminPaymentMethodController::class, 'regenerateCallbackToken'])->name('payment-methods.callback-token');
            Route::post('payment-methods', [AdminPaymentMethodController::class, 'store'])->name('payment-methods.store');
            Route::put('payment-methods/{paymentMethod}', [AdminPaymentMethodController::class, 'update'])->name('payment-methods.update');
            Route::post('payment-methods/{paymentMethod}/qr', [AdminPaymentMethodController::class, 'uploadQr'])->name('payment-methods.qr');
            Route::delete('payment-methods/{paymentMethod}/qr', [AdminPaymentMethodController::class, 'removeQr'])->name('payment-methods.qr.remove');
        });

        // --- Support chat ------------------------------------------
        // Registered first so "auto-reply" isn't taken for a {conversation} id.
        Route::middleware('can:chat.manage')->group(function () {
            Route::get('messages/auto-reply', [\App\Http\Controllers\Admin\AutoReplySettingsController::class, 'edit'])->name('chat.auto-reply.edit');
            Route::put('messages/auto-reply', [\App\Http\Controllers\Admin\AutoReplySettingsController::class, 'update'])->name('chat.auto-reply.update');
        });
        Route::middleware('can:chat.view')->group(function () {
            Route::get('messages', [AdminChatController::class, 'index'])->name('chat.index');
            Route::get('messages/create', [AdminChatController::class, 'create'])->name('chat.create');
            Route::get('messages/{conversation}', [AdminChatController::class, 'show'])->name('chat.show');
            Route::get('messages/{conversation}/fetch', [AdminChatController::class, 'fetch'])->name('chat.fetch');
            Route::get('messages/{conversation}/file/{message}', [AdminChatController::class, 'attachment'])->name('chat.attachment');
            Route::middleware('can:remote_support.control')->group(function () {
                Route::post('messages/{conversation}/remote-support', [\App\Http\Controllers\RemoteSupportController::class, 'store'])
                    ->name('chat.remote-support.store');
                Route::get('remote-support/{remoteSupportSession}/screen', [\App\Http\Controllers\RemoteSupportController::class, 'screen'])
                    ->name('chat.remote-support.screen');
                Route::get('remote-support/{remoteSupportSession}/status', [\App\Http\Controllers\RemoteSupportController::class, 'status'])
                    ->name('chat.remote-support.status');
                Route::post('remote-support/{remoteSupportSession}/end', [\App\Http\Controllers\RemoteSupportController::class, 'end'])
                    ->name('chat.remote-support.end');
            });
        });
        Route::middleware('can:chat.manage')->group(function () {
            Route::post('messages/create', [AdminChatController::class, 'start'])->name('chat.start');
            Route::post('messages/broadcast', [AdminChatController::class, 'broadcast'])->middleware('throttle:3,1')->name('chat.broadcast');
            Route::post('messages/{conversation}', [AdminChatController::class, 'store'])->name('chat.store');
            Route::post('messages/{conversation}/call', [\App\Http\Controllers\SupportCallController::class, 'store'])->middleware('throttle:6,1')->name('chat.call');
            Route::put('messages/{conversation}/{message}', [AdminChatController::class, 'update'])->name('chat.update');
            Route::delete('messages/{conversation}/{message}', [AdminChatController::class, 'destroy'])->name('chat.destroy');
        });

        // --- Internal team chat (private 1:1 chats + groups) ---------
        // Group chats. Registered before the {conversation} routes below, which
        // would otherwise swallow "groups/…" paths.
        Route::prefix('team-chat/groups')->name('team-chat.groups.')->whereNumber('group')->group(function () {
            $c = \App\Http\Controllers\Admin\AdminGroupChatController::class;
            Route::get('new', [$c, 'create'])->name('create');
            Route::post('/', [$c, 'store'])->name('store');
            Route::get('{group}', [$c, 'show'])->name('show');
            Route::get('{group}/fetch', [$c, 'fetch'])->name('fetch');
            Route::post('{group}', [$c, 'send'])->name('send');
            Route::get('{group}/settings', [$c, 'settings'])->name('settings');
            Route::put('{group}/settings', [$c, 'update'])->name('update');
            Route::delete('{group}/settings', [$c, 'destroy'])->name('destroy');
            Route::put('{group}/{message}', [$c, 'updateMessage'])->whereNumber('message')->name('message.update');
            Route::delete('{group}/{message}', [$c, 'destroyMessage'])->whereNumber('message')->name('message.destroy');
            Route::get('{group}/file/{message}', [$c, 'attachment'])->whereNumber('message')->name('attachment');
        });

        Route::get('team-chat', [\App\Http\Controllers\Admin\TeamChatController::class, 'index'])->name('team-chat.index');
        Route::post('team-chat/start/{admin}', [\App\Http\Controllers\Admin\TeamChatController::class, 'start'])->name('team-chat.start');
        // Old shared-thread links (/admin/team-chat/{id}) land on the chat list.
        Route::get('team-chat/{conversation}', [\App\Http\Controllers\Admin\TeamChatController::class, 'legacy'])->whereNumber('conversation')->name('team-chat.show');

        // --- Subscriptions ----------------------------------------
        Route::middleware('can:subscriptions.view')->group(function () {
            Route::get('subscriptions', [AdminSubscriptionController::class, 'index'])->name('subscriptions.index');
            Route::get('subscriptions/{subscription}', [AdminSubscriptionController::class, 'show'])->name('subscriptions.show');
        });
        Route::middleware('can:subscriptions.manage')->group(function () {
            Route::post('subscriptions/{subscription}/extend', [AdminSubscriptionController::class, 'extend'])->name('subscriptions.extend');
            Route::post('subscriptions/{subscription}/suspend', [AdminSubscriptionController::class, 'suspend'])->name('subscriptions.suspend');
            Route::post('subscriptions/{subscription}/revoke', [AdminSubscriptionController::class, 'revoke'])->name('subscriptions.revoke');
            Route::post('subscriptions/{subscription}/expire', [AdminSubscriptionController::class, 'expire'])->name('subscriptions.expire');
        });

        // --- Refunds (admins with refunds.manage only) ------------
        Route::post('subscriptions/{subscription}/refund', [\App\Http\Controllers\Admin\RefundController::class, 'store'])
            ->middleware(['can:refunds.manage', 'throttle:10,1'])->name('subscriptions.refund');

        // --- Reports ---------------------------------------------
        Route::middleware('can:reports.view')->group(function () {
            Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/analytics', [ReportController::class, 'analytics'])->name('reports.analytics');
            Route::get('reports/customers', [ReportController::class, 'customers'])->name('reports.customers');
            Route::get('reports/revenue', [ReportController::class, 'revenue'])->name('reports.revenue');
            Route::get('reports/orders', [ReportController::class, 'orders'])->name('reports.orders');
            Route::get('reports/products', [ReportController::class, 'products'])->name('reports.products');
            Route::get('reports/accounts', [ReportController::class, 'accounts'])->name('reports.accounts');
            Route::get('reports/subscriptions', [ReportController::class, 'subscriptions'])->name('reports.subscriptions');
        });

        // --- Notifications (personal — every admin) --------------
        Route::get('notifications', [AdminNotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/{notification}/open', [AdminNotificationController::class, 'open'])->name('notifications.open');
        Route::post('notifications/mark-all-read', [AdminNotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-read');
        Route::post('notifications/{notification}/read', [AdminNotificationController::class, 'markAsRead'])->name('notifications.mark-read');
        Route::delete('notifications', [AdminNotificationController::class, 'destroyAll'])->name('notifications.destroy-all');
        Route::delete('notifications/{notification}', [AdminNotificationController::class, 'destroy'])->name('notifications.destroy');

        Route::middleware('can:activity_logs.view')->group(function () {
            Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        });

        Route::middleware('can:deleted_records.view')->group(function () {
            Route::get('deleted-records', [DeletedRecordController::class, 'index'])->name('deleted-records.index');
            Route::get('deleted-records/{deletedRecord}', [DeletedRecordController::class, 'show'])->name('deleted-records.show');
        });

        Route::middleware('can:error_logs.view')->group(function () {
            Route::get('error-logs', [ErrorLogController::class, 'index'])->name('error-logs.index');
            Route::post('error-logs/clear-resolved', [ErrorLogController::class, 'clearResolved'])->name('error-logs.clear-resolved');
            Route::get('error-logs/{errorLog}', [ErrorLogController::class, 'show'])->name('error-logs.show');
            Route::post('error-logs/{errorLog}/resolve', [ErrorLogController::class, 'resolve'])->name('error-logs.resolve');
            Route::post('error-logs/{errorLog}/reopen', [ErrorLogController::class, 'reopen'])->name('error-logs.reopen');
            Route::delete('error-logs/{errorLog}', [ErrorLogController::class, 'destroy'])->name('error-logs.destroy');
        });

        // --- Website chatbot (API keys, provider, model) ------------------
        Route::middleware('can:chatbot.manage')->prefix('chatbot')->name('chatbot.')->controller(\App\Http\Controllers\Admin\ChatbotSettingsController::class)->group(function () {
            Route::get('/', 'edit')->name('edit');
            Route::put('/', 'update')->name('update');
            Route::post('test', 'test')->middleware('throttle:10,1')->name('test');
        });

        Route::middleware('can:settings.manage')->group(function () {
            Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
            Route::post('settings', [SettingController::class, 'update'])->name('settings.update');
            Route::post('settings/branding', [SettingController::class, 'updateBranding'])->name('settings.branding.update');
            Route::post('settings/downloads', [SettingController::class, 'updateDownloads'])->name('settings.downloads.update');
            Route::post('settings/dev', [SettingController::class, 'updateDev'])->name('settings.dev.update');
            Route::post('settings/registration', [SettingController::class, 'updateRegistration'])->name('settings.registration.update');
            Route::post('settings/mail', [SettingController::class, 'updateMail'])->name('settings.mail.update');
            Route::post('settings/mail/test', [SettingController::class, 'testMail'])->name('settings.mail.test');
        });


        // --- Home page people: testimonials to approve + Best of month / year ---
        Route::middleware('can:testimonials.manage')->prefix('testimonials')->name('testimonials.')->whereNumber(['testimonial', 'spotlight'])
            ->controller(\App\Http\Controllers\Admin\TestimonialController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/spotlights', 'storeSpotlight')->middleware('throttle:20,1')->name('spotlights.store');
                Route::post('/spotlights/{spotlight}/toggle', 'toggleSpotlight')->name('spotlights.toggle');
                Route::delete('/spotlights/{spotlight}', 'destroySpotlight')->name('spotlights.destroy');
                Route::post('/{testimonial}/approve', 'approve')->name('approve');
                Route::post('/{testimonial}/reject', 'reject')->name('reject');
                Route::post('/{testimonial}/feature', 'feature')->name('feature');
                Route::delete('/{testimonial}', 'destroy')->name('destroy');
            });

        // --- Documents edited in the browser (WordCraft) ---
        Route::middleware('can:documents.manage')->prefix('documents')->name('documents.')->whereNumber(['document', 'version', 'share'])
            ->controller(\App\Http\Controllers\Admin\DocumentController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
                Route::get('/lookup/requests', 'requests')->middleware('throttle:60,1')->name('requests');
                Route::get('/{document}', 'show')->name('show');
                Route::get('/{document}/file', 'file')->name('file');
                Route::post('/{document}/save', 'save')->middleware('throttle:documents-save')->name('save');
                Route::patch('/{document}', 'rename')->name('rename');
                Route::post('/{document}/attach-pdf', 'attachPdf')->middleware('throttle:20,1')->name('attach-pdf');
                Route::post('/{document}/grammar', 'grammar')->middleware('throttle:documents-grammar')->name('grammar');
                Route::get('/{document}/versions', 'versions')->name('versions');
                Route::get('/{document}/versions/{version}/download', 'download')->name('download');
                Route::post('/{document}/versions/{version}/restore', 'restore')->name('restore');
                Route::post('/{document}/share', 'share')->name('share');
                Route::delete('/{document}/share/{share}', 'unshare')->name('unshare');
                Route::delete('/{document}', 'destroy')->name('destroy');
            });

        // --- Customer feedback inbox ---
        Route::middleware('can:feedback.manage')->prefix('feedback')->name('feedback.')->whereNumber('feedback')
            ->controller(\App\Http\Controllers\Admin\FeedbackController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{feedback}/screenshot', 'screenshot')->name('screenshot');
                Route::patch('/{feedback}', 'update')->name('update');
                Route::delete('/{feedback}', 'destroy')->name('destroy');
            });

        // --- Research library -----------------------------------------
        // --- Research instructors: only their assigned work, student's name hidden ---
        Route::controller(\App\Http\Controllers\Admin\ResearchSupervisionController::class)
            ->prefix('research-supervision')->name('research-supervision.')
            ->middleware('can:research_requests.supervise')
            ->whereNumber(['researchRequest', 'file', 'message'])
            ->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('/{researchRequest}', 'show')->name('show');
                Route::get('/{researchRequest}/files/{file}', 'file')->name('file');
                Route::post('/{researchRequest}/messages', 'message')->middleware('throttle:30,1')->name('message');
                Route::put('/{researchRequest}/messages/{message}', 'updateMessage')->middleware('throttle:30,1')->name('message.update');
                Route::delete('/{researchRequest}/messages/{message}', 'destroyMessage')->middleware('throttle:30,1')->name('message.destroy');
                Route::post('/{researchRequest}/deliver', 'deliver')->middleware('throttle:20,1')->name('deliver');
                Route::post('/{researchRequest}/stage', 'stage')->middleware('throttle:30,1')->name('stage');
            });

        // --- Research work requests (customers ordering research work) ---------
        Route::prefix('research-requests')->name('research-requests.')->whereNumber(['researchRequest', 'file', 'stage', 'message'])->group(function () {
            $rr = \App\Http\Controllers\Admin\ResearchRequestController::class;
            $st = \App\Http\Controllers\Admin\ResearchRequestStageController::class;

            Route::middleware('can:research_requests.view')->group(function () use ($rr, $st) {
                Route::get('/', [$rr, 'index'])->name('index');
                Route::get('/stages', [$st, 'index'])->name('stages.index');
                Route::get('/{researchRequest}', [$rr, 'show'])->name('show');
                Route::get('/{researchRequest}/files/{file}', [$rr, 'file'])->name('file');
            });

            Route::middleware('can:research_requests.manage')->group(function () use ($rr, $st) {
                Route::post('/{researchRequest}/stage', [$rr, 'stage'])->middleware('throttle:60,1')->name('stage');
                Route::post('/{researchRequest}/assign', [$rr, 'assign'])->name('assign');
                Route::post('/{researchRequest}/quote', [$rr, 'quote'])->name('quote');
                Route::post('/{researchRequest}/quote/accept-counter', [$rr, 'acceptCounter'])->middleware('throttle:20,1')->name('quote.accept-counter');
                Route::post('/{researchRequest}/messages', [$rr, 'message'])->middleware('throttle:30,1')->name('message');
                Route::put('/{researchRequest}/messages/{message}', [$rr, 'updateMessage'])->middleware('throttle:30,1')->name('message.update');
                Route::delete('/{researchRequest}/messages/{message}', [$rr, 'destroyMessage'])->middleware('throttle:30,1')->name('message.destroy');
                Route::post('/{researchRequest}/files/{file}/edit', [$rr, 'editInWordcraft'])->middleware('throttle:20,1')->name('file.edit');
                Route::post('/{researchRequest}/deliver', [$rr, 'deliver'])->middleware('throttle:20,1')->name('deliver');
                Route::put('/{researchRequest}/details', [$rr, 'details'])->name('details');
                Route::post('/{researchRequest}/cancel', [$rr, 'cancel'])->name('cancel');
                Route::post('/{researchRequest}/reopen', [$rr, 'reopen'])->name('reopen');
                Route::delete('/{researchRequest}', [$rr, 'destroy'])->name('destroy');

                Route::post('/stages', [$st, 'store'])->name('stages.store');
                Route::post('/stages/reorder', [$st, 'reorder'])->name('stages.reorder');
                Route::put('/stages/{stage}', [$st, 'update'])->name('stages.update');
                Route::post('/stages/{stage}/move', [$st, 'move'])->name('stages.move');
                Route::delete('/stages/{stage}', [$st, 'destroy'])->name('stages.destroy');
            });
        });

        Route::middleware('can:research.view')->group(function () {
            Route::get('research',[\App\Http\Controllers\Admin\ResearchController::class, 'index'])->name('research.index');
            Route::get('research/categories', [\App\Http\Controllers\Admin\ResearchController::class, 'categories'])->name('research.categories');
            Route::get('research/{research}', [\App\Http\Controllers\Admin\ResearchController::class, 'show'])->name('research.show');
            Route::get('research/{research}/chapters/{chapter}', [\App\Http\Controllers\Admin\ResearchController::class, 'readChapter'])->name('research.read');
        });
        Route::middleware('can:research.manage')->group(function () {
            Route::post('research/{research}/approve', [\App\Http\Controllers\Admin\ResearchController::class, 'approve'])->name('research.approve');
            Route::post('research/{research}/request-changes', [\App\Http\Controllers\Admin\ResearchController::class, 'requestChanges'])->name('research.request-changes');
            Route::post('research/{research}/reject', [\App\Http\Controllers\Admin\ResearchController::class, 'reject'])->name('research.reject');
            Route::post('research/{research}/unpublish', [\App\Http\Controllers\Admin\ResearchController::class, 'unpublish'])->name('research.unpublish');
            Route::delete('research/{research}', [\App\Http\Controllers\Admin\ResearchController::class, 'destroy'])->name('research.destroy');
            Route::post('research-categories', [\App\Http\Controllers\Admin\ResearchController::class, 'storeCategory'])->name('research.categories.store');
            Route::put('research-categories/{category}', [\App\Http\Controllers\Admin\ResearchController::class, 'updateCategory'])->name('research.categories.update');
            Route::delete('research-categories/{category}', [\App\Http\Controllers\Admin\ResearchController::class, 'destroyCategory'])->name('research.categories.destroy');
        });
    });

// ROOM — live classroom & video learning (learn.*, studio.*, admin.learning.*)
require __DIR__.'/learning.php';

// HR module (/hr): same login, HR permissions, passcode for super admins and executives
require __DIR__.'/hr.php';

// Digital Marketing module (/digital): same login, digital.* permissions, passcode for admins
require __DIR__.'/digital.php';

// Finance module (/admin/finance): per-user passcode, finance.* permissions
require __DIR__.'/finance.php';

require __DIR__.'/auth.php';
