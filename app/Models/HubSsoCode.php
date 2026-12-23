<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One-time login code handed to MChat / VPN after the user signs in here.
 * Only its sha256 is stored; it is bound to the client, redirect URI and a
 * PKCE challenge, lives `hub.sso.code_ttl` seconds and works once.
 */
class HubSsoCode extends Model
{
    protected $guarded = [];

    protected $casts = [
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
