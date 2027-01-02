<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Sign in with MbunieEduHub" for the MbunieTech website (mt.co.tz) and for
 * company file sharing (file.mt.co.tz).
 *
 *  GET /sso/launch?target=mt      signed-in user -> mt.co.tz with a 90 second token
 *  GET /sso/launch?target=files   admins only    -> file.mt.co.tz, same kind of token
 *  GET /sso/launch?target=chat    signed-in user -> chart.mbunie.tech (MChat), which also
 *                                 requires the address to be active Mbunie Tech staff
 *  GET /sso/logout?redirect&exp&sig   ends the session when mt.co.tz asks to
 *
 * Both sides share SSO_SHARED_SECRET. MbunieTech matches accounts by email, so
 * launch is only reachable with a verified address.
 */
class MbunieTechSsoController extends Controller
{
    public function launch(Request $request): RedirectResponse
    {
        $target = $request->query('target');
        abort_unless(in_array($target, ['mt', 'files', 'chat'], true), 404);

        $secret = (string) config('services.mbunietech.secret');
        abort_if($secret === '', 503, 'Single sign-on is not configured.');

        $user = $request->user();
        abort_if($user->is_guest || $user->status !== 'active', 403, 'This account cannot sign in to MbunieTech.');

        // File sharing makes anyone it lets in this way a super admin there.
        abort_if($target === 'files' && ! $user->isAdmin() && ! $user->isSuperAdmin(), 403, 'Only administrators can sign in to file sharing.');

        // While the emailed code is switched off, accounts are marked verified without
        // proof. MbunieTech trusts the address, so those accounts stay out.
        abort_if(
            ActivityLog::where('action', 'registered_without_code')->where('entity_id', $user->id)->exists(),
            403,
            'Your email address has not been confirmed, so it cannot be used to sign in to MbunieTech.'
        );

        $now = time();
        $unsigned = $this->encode(['alg' => 'HS256', 'typ' => 'JWT']).'.'.$this->encode([
            'iss' => 'mbunie-edu',
            'aud' => $target,
            'sub' => strtolower(trim($user->email)),
            'name' => (string) $user->name,
            // MbunieTech makes an "admin" a system administrator there, so only
            // super admins get it; limited EDU admins arrive as ordinary users.
            // File sharing only knows the two admin roles.
            'role' => $user->isSuperAdmin() ? 'super_admin' : ($target === 'files' ? 'admin' : 'user'),
            'iat' => $now,
            'exp' => $now + 90,
            'jti' => bin2hex(random_bytes(8)),
        ]);
        $token = $unsigned.'.'.$this->base64Url(hash_hmac('sha256', $unsigned, $secret, true));

        $url = match ($target) {
            'files' => (string) config('services.mbunietech.files_url'),
            'chat' => (string) config('services.mbunietech.chat_url'),
            default => config('services.mbunietech.url').'/auth/sso',
        };

        return redirect()->away($url.'?'.http_build_query(['token' => $token]));
    }

    public function logout(Request $request): RedirectResponse
    {
        $secret = (string) config('services.mbunietech.secret');
        $redirect = (string) $request->query('redirect');
        $exp = (string) $request->query('exp');

        $valid = $secret !== ''
            && str_starts_with($redirect, config('services.mbunietech.url').'/')
            && ctype_digit($exp) && (int) $exp >= time() && (int) $exp <= time() + 600
            && hash_equals(hash_hmac('sha256', "logout\n{$redirect}\n{$exp}", $secret), (string) $request->query('sig'));

        abort_unless($valid, 403, 'This sign-out link is invalid or has expired.');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away($redirect);
    }

    private function encode(array $data): string
    {
        return $this->base64Url(json_encode($data, JSON_UNESCAPED_SLASHES));
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
