<?php

namespace App\Http\Middleware;

use App\Hub\HubSignature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admits a request only when it is signed by a configured peer system with a
 * fresh timestamp. The verified peer name is left in the `hub_source` attribute.
 */
class VerifyHubSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $source = (string) $request->header('X-Hub-Source');
        $timestamp = (string) $request->header('X-Hub-Timestamp');
        $signature = (string) $request->header('X-Hub-Signature');
        $secret = config("hub.peers.{$source}.secret");

        if ($source === '' || blank($secret) || ! ctype_digit($timestamp) || $signature === '') {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        if (abs(now()->timestamp - (int) $timestamp) > config('hub.tolerance', 300)) {
            return response()->json(['error' => 'stale_request'], 401);
        }

        if (! HubSignature::verify($secret, (int) $timestamp, $request->getContent(), $signature)) {
            return response()->json(['error' => 'bad_signature'], 401);
        }

        $request->attributes->set('hub_source', $source);

        return $next($request);
    }
}
