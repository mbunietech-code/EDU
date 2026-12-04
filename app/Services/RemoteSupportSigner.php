<?php

namespace App\Services;

use App\Models\RemoteSupportSession;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Opens MeshCentral for an admin who is already signed in to MbunieHub.
 *
 * The MeshCentral master key stays on the VPS. A small signer there
 * (deploy/meshcentral/signer) returns a token that works once, for two minutes,
 * and only for a restricted account that sees the Support device group. We only
 * hold a shared secret and sign each request with it.
 */
class RemoteSupportSigner
{
    public function isReady(): bool
    {
        return filled(config('remote_support.meshcentral_url'))
            && filled(config('remote_support.signer_url'))
            && filled(config('remote_support.signer_secret'));
    }

    /** A one-time MeshCentral address to put inside the screen page. */
    public function screenUrl(RemoteSupportSession $session, User $admin): string
    {
        if (! $this->isReady()) {
            throw new RuntimeException('Remote support signer is not configured.');
        }

        $body = json_encode(['admin' => (int) $admin->id, 'code' => $session->code], JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $nonce = bin2hex(random_bytes(16));

        $response = Http::connectTimeout(5)->timeout(10)
            ->withHeaders([
                'X-Timestamp' => $timestamp,
                'X-Nonce' => $nonce,
                'X-Signature' => hash_hmac('sha256', "{$timestamp}\n{$nonce}\n{$body}", (string) config('remote_support.signer_secret')),
            ])
            ->withBody($body, 'application/json')
            ->post((string) config('remote_support.signer_url'));

        $token = $response->successful() ? $response->json('token') : null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Remote support signer refused the request (HTTP '.$response->status().').');
        }

        return rtrim((string) config('remote_support.meshcentral_url'), '/').'/?'.http_build_query([
            'login' => $token,
            'viewmode' => 1,   // the device list
            'hide' => 21,      // no MeshCentral masthead, footer or side menu
        ], '', '&', PHP_QUERY_RFC3986);
    }
}
