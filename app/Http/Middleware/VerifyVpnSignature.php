<?php

namespace App\Http\Middleware;

use App\Services\MvpnClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admits calls from the Mbunie VPN server only: the same shared partner secret
 * and signature that EduHub uses when it calls the VPN, in the other direction.
 */
class VerifyVpnSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.mvpn.partner_secret');
        if (strlen($secret) < 32) {
            return response()->json(['error' => 'partner_api_disabled'], 503);
        }

        $ts = (string) $request->header('X-Mvpn-Timestamp');
        if (! ctype_digit($ts) || abs(now()->timestamp - (int) $ts) > 300) {
            return response()->json(['error' => 'stale_or_missing_timestamp'], 401);
        }

        $expected = MvpnClient::sign($secret, (int) $ts, $request->getMethod(), $request->getRequestUri(), $request->getContent());
        if (! hash_equals($expected, (string) $request->header('X-Mvpn-Signature'))) {
            return response()->json(['error' => 'bad_signature'], 401);
        }

        return $next($request);
    }
}
