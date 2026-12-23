<?php

namespace App\Http\Controllers;

use App\Models\HubSsoCode;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * "Login with MbunieHub" for Mbunie AI, MChat and VPN (EDU is the identity provider).
 *
 *  1. The app opens GET /sso/authorize?client=vpn&redirect_uri=…&state=…
 *     &code_challenge=…&code_challenge_method=S256 in a browser.
 *  2. The user signs in here as usual; we redirect to redirect_uri with a
 *     one-time code.
 *  3. The app gives the code + PKCE verifier to its own backend, which calls
 *     POST /api/hub/sso/exchange (hub-signed) and gets the user's identity.
 */
class SsoController extends Controller
{
    // Not authorize(): that name belongs to AuthorizesRequests on the base controller.
    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client' => ['required', 'string'],
            'redirect_uri' => ['required', 'string', 'max:255'],
            'state' => ['required', 'string', 'max:255'],
            'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43,128}$/'],
            'code_challenge_method' => ['required', 'in:S256'],
        ]);

        // Never redirect anywhere that is not registered for the client.
        abort_unless(self::redirectAllowed($data['client'], $data['redirect_uri']), 400, 'Invalid SSO client or redirect URI.');

        $user = $request->user();
        abort_if($user->is_guest || $user->status !== 'active', 403, 'This account cannot sign in to other Mbunie apps.');

        $code = Str::random(48);
        HubSsoCode::create([
            'code_hash' => hash('sha256', $code),
            'client' => $data['client'],
            'user_id' => $user->id,
            'redirect_uri' => $data['redirect_uri'],
            'code_challenge' => $data['code_challenge'],
            'expires_at' => now()->addSeconds(config('hub.sso.code_ttl', 120)),
        ]);

        $sep = str_contains($data['redirect_uri'], '?') ? '&' : '?';

        return redirect()->away($data['redirect_uri'].$sep.http_build_query([
            'code' => $code,
            'state' => $data['state'],
        ]));
    }

    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:128'],
            'code_verifier' => ['required', 'string', 'regex:/^[A-Za-z0-9._~-]{43,128}$/'],
            'redirect_uri' => ['required', 'string', 'max:255'],
        ]);

        $sso = HubSsoCode::where('code_hash', hash('sha256', $data['code']))
            ->where('client', $request->attributes->get('hub_source'))
            ->first();

        $challenge = rtrim(strtr(base64_encode(hash('sha256', $data['code_verifier'], true)), '+/', '-_'), '=');

        $valid = $sso
            && $sso->used_at === null
            && $sso->expires_at->isFuture()
            && hash_equals($sso->redirect_uri, $data['redirect_uri'])
            && hash_equals($sso->code_challenge, $challenge)
            // Claim it atomically so a replayed code can never win twice.
            && HubSsoCode::whereKey($sso->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;

        if (! $valid) {
            return response()->json(['error' => 'invalid_grant'], 400);
        }

        $user = $sso->user;
        if (! $user || $user->is_guest || $user->status !== 'active') {
            return response()->json(['error' => 'account_unavailable'], 403);
        }

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified' => $user->email_verified_at !== null,
                'role' => $user->roleName(),
            ],
            'entitlement' => $this->entitlementFor($user),
        ]);
    }

    /** Active Mbunie AI plan bought on this Hub, if the plans table has the mapping column. */
    private function entitlementFor(User $user): ?array
    {
        try {
            if (! Schema::hasColumn('plans', 'mbunie_plan_code')) {
                return null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        $subscription = Subscription::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['active', 'expiring_soon'])
            ->whereDate('expiry_date', '>=', now(config('app.timezone'))->toDateString())
            ->whereHas('plan', fn ($q) => $q->whereNotNull('mbunie_plan_code'))
            ->with('plan')
            ->orderByDesc('expiry_date')
            ->first();

        if (! $subscription || ! $subscription->plan?->mbunie_plan_code) {
            return null;
        }

        return [
            'plan' => $subscription->plan->mbunie_plan_code,
            'plan_name' => $subscription->plan->name,
            'starts_at' => $subscription->start_date?->toDateString(),
            'expires_at' => $subscription->expiry_date?->toDateString(),
            'subscription_id' => (string) $subscription->id,
        ];
    }

    /**
     * Exact match against hub.sso.clients, except that a loopback redirect
     * (http://127.0.0.1/…) may use any port — desktop apps listen on a free
     * port (RFC 8252 §7.3).
     */
    public static function redirectAllowed(string $client, string $uri): bool
    {
        $allowed = config('hub.sso.clients', [])[$client] ?? [];

        if (in_array($uri, $allowed, true)) {
            return true;
        }

        $parts = parse_url($uri);
        if (($parts['scheme'] ?? null) !== 'http' || ($parts['host'] ?? null) !== '127.0.0.1' || isset($parts['user'])) {
            return false;
        }

        return in_array('http://127.0.0.1'.($parts['path'] ?? ''), $allowed, true);
    }
}
