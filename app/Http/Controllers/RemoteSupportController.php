<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\RemoteSupportSession;
use App\Services\RemoteSupportSigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Remote support: an admin asks to control a customer's computer, the customer
 * allows it on a one-time page, and the session can be ended by either side.
 * The desktop control itself runs on MeshCentral; this controller owns the
 * request, the consent record, the audit trail and the expiry.
 */
class RemoteSupportController extends Controller
{
    /** Admin: open a new remote support request for this customer. */
    public function store(Request $request, Conversation $conversation): RedirectResponse
    {
        abort_if($conversation->isExternalOnly(), 422, 'Remote support needs a customer with an EduHub account.');

        abort_unless($request->user()?->is_admin, 403);
        abort_unless(config('remote_support.enabled'), 403, 'Remote support is turned off.');

        // One live request per customer at a time; close the old one with an audit entry.
        RemoteSupportSession::query()
            ->where('conversation_id', $conversation->id)
            ->whereIn('status', [RemoteSupportSession::STATUS_PENDING, RemoteSupportSession::STATUS_ALLOWED])
            ->get()
            ->each(function (RemoteSupportSession $old) use ($request) {
                $old->update([
                    'status' => RemoteSupportSession::STATUS_ENDED,
                    'ended_at' => now(),
                    'ended_by' => $request->user()->id,
                ]);
                $old->recordEvent('replaced', $request->user()->id);
            });

        $session = RemoteSupportSession::create([
            'conversation_id' => $conversation->id,
            'user_id' => $conversation->user_id,
            'admin_id' => $request->user()->id,
            'token' => Str::random(48),
            'code' => $this->uniqueCode(),
            'status' => RemoteSupportSession::STATUS_PENDING,
            'provider' => config('remote_support.provider'),
            'expires_at' => now()->addMinutes(max(5, (int) config('remote_support.session_minutes', 30))),
        ]);

        $session->recordEvent('requested');
        ActivityLog::log('remote_support.requested', 'remote_support_session', $session->id, [
            'user_id' => $session->user_id,
            'admin_id' => $session->admin_id,
        ]);

        return back()->with('status', 'Remote support request created. Send the link to the customer.');
    }

    /** Admin: end a session immediately. */
    public function end(Request $request, RemoteSupportSession $remoteSupportSession): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);

        $this->close($remoteSupportSession, 'ended', $request->user()->id);

        // Leaving the screen page is what drops the connection, so never go back to it.
        $to = $request->boolean('from_screen') ? $this->chatRedirect($remoteSupportSession) : back();

        return $to->with('status', 'Remote support session ended.');
    }

    /** Admin: the customer's screen, inside MbunieHub, with no second sign-in. */
    public function screen(Request $request, RemoteSupportSession $remoteSupportSession, RemoteSupportSigner $signer): Response|RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);
        abort_unless(config('remote_support.enabled'), 403, 'Remote support is turned off.');

        $remoteSupportSession->expireIfNeeded();

        if ($remoteSupportSession->status !== RemoteSupportSession::STATUS_ALLOWED) {
            return $this->chatRedirect($remoteSupportSession)
                ->withErrors(['remote_support' => 'The customer has not allowed this session, or it has ended.']);
        }

        try {
            $screenUrl = $signer->screenUrl($remoteSupportSession, $request->user());
        } catch (\Throwable $e) {
            report($e);
            $screenUrl = null;
        }

        if ($screenUrl !== null) {
            $remoteSupportSession->recordEvent('opened', $request->user()->id);
            ActivityLog::log('remote_support.opened', 'remote_support_session', $remoteSupportSession->id, [
                'admin_id' => $request->user()->id,
                'customer_id' => $remoteSupportSession->user_id,
            ]);
        }

        // The page carries a one-time login: never cache it.
        return response()
            ->view('admin.remote-support.screen', [
                'session' => $remoteSupportSession->load('user'),
                'screenUrl' => $screenUrl,
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /** Admin: polled while waiting for the customer, and while the screen is open. */
    public function status(Request $request, RemoteSupportSession $remoteSupportSession): JsonResponse
    {
        abort_unless($request->user()?->is_admin, 403);

        $remoteSupportSession->expireIfNeeded();

        return response()->json([
            'status' => $remoteSupportSession->status,
            'open' => $remoteSupportSession->isOpen(),
        ]);
    }

    /** Customer: the consent page behind the one-time link. */
    public function show(Request $request, string $token): View
    {
        $session = $this->findSession($token);
        abort_unless((int) $request->user()->id === (int) $session->user_id, 403);

        $session->expireIfNeeded();

        return view('remote-support.show', [
            'session' => $session->load('admin'),
            'engineReady' => filled(config('remote_support.meshcentral_url')),
        ]);
    }

    /** Customer: allow the agent to connect. */
    public function allow(Request $request, string $token): RedirectResponse
    {
        $session = $this->findSession($token);
        abort_unless((int) $request->user()->id === (int) $session->user_id, 403);

        $session->expireIfNeeded();

        if (! $session->isOpen() || $session->status !== RemoteSupportSession::STATUS_PENDING) {
            return back()->withErrors(['consent' => 'This request is no longer open. Ask support to send a new one.']);
        }

        $request->validate(['consent' => ['accepted']]);

        $session->update([
            'status' => RemoteSupportSession::STATUS_ALLOWED,
            'consented_at' => now(),
            'consent_ip' => $request->ip(),
            'consent_user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        $session->recordEvent('allowed');
        ActivityLog::log('remote_support.allowed', 'remote_support_session', $session->id, [
            'admin_id' => $session->admin_id,
            'customer_id' => $session->user_id,
        ]);

        return back()->with('status', 'Thank you. Remote support is now allowed.');
    }

    /** Customer: stop the session at any time. */
    public function endByCustomer(Request $request, string $token): RedirectResponse
    {
        $session = $this->findSession($token);
        abort_unless((int) $request->user()->id === (int) $session->user_id, 403);

        $this->close($session, 'ended_by_customer', $request->user()->id);

        return back()->with('status', 'Remote support session ended.');
    }

    private function close(RemoteSupportSession $session, string $event, int $actorId): void
    {
        if (in_array($session->status, [RemoteSupportSession::STATUS_PENDING, RemoteSupportSession::STATUS_ALLOWED], true)) {
            $session->update([
                'status' => RemoteSupportSession::STATUS_ENDED,
                'ended_at' => now(),
                'ended_by' => $actorId,
            ]);
            $session->recordEvent($event, $actorId);
            ActivityLog::log('remote_support.'.$event, 'remote_support_session', $session->id, [
                'actor_id' => $actorId,
            ]);
        }
    }

    private function chatRedirect(RemoteSupportSession $session): RedirectResponse
    {
        return $session->conversation_id
            ? redirect()->route('admin.chat.show', $session->conversation_id)
            : redirect()->route('admin.chat.index');
    }

    private function findSession(string $token): RemoteSupportSession
    {
        return RemoteSupportSession::query()->where('token', $token)->firstOrFail();
    }

    private function uniqueCode(): string
    {
        do {
            $code = strtoupper(Str::random(6));
            $code = preg_replace('/[^A-Z0-9]/', '', $code) ?: 'SUPPORT';
        } while (RemoteSupportSession::query()->where('code', $code)->exists());

        return $code;
    }
}
