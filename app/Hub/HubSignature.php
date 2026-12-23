<?php

namespace App\Hub;

/**
 * HMAC-SHA256 over "{timestamp}.{raw body}", sent as "sha256=<hex>".
 * Identical in EDU, MChat and VPN — change all three together.
 */
final class HubSignature
{
    public static function sign(string $secret, int $timestamp, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function verify(string $secret, int $timestamp, string $body, string $signature): bool
    {
        return hash_equals(self::sign($secret, $timestamp, $body), $signature);
    }
}
