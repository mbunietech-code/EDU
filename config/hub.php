<?php

/*
|--------------------------------------------------------------------------
| Mbunie hub — system-to-system events between EDU, MChat and VPN
|--------------------------------------------------------------------------
|
| Every request is signed with HMAC-SHA256 using a secret shared by the two
| systems involved (EDU's HUB_VPN_SECRET == VPN's HUB_EDU_SECRET). A peer
| without both url and secret is simply skipped.
|
*/

return [
    // This system's name on the hub: edu | mchat | vpn
    'system' => env('HUB_SYSTEM', 'edu'),

    // Requests whose timestamp is further than this from now are refused (replay guard).
    'tolerance' => (int) env('HUB_TOLERANCE', 300),

    // Undelivered events stop retrying after this many attempts.
    'max_attempts' => (int) env('HUB_MAX_ATTEMPTS', 12),

    'peers' => [
        'vpn' => [
            'url' => env('HUB_VPN_URL'),       // https://vpn.mbuniehub.com/api/hub/events
            'secret' => env('HUB_VPN_SECRET'),
        ],
        'mchat' => [
            'url' => env('HUB_MCHAT_URL'),     // https://chart.mbuniehub.com/api/v1/hub/events
            'secret' => env('HUB_MCHAT_SECRET'),
        ],
        'mbunie' => [
            'url' => env('HUB_MBUNIE_URL', 'https://mbunie.tech/api/hub/events'),
            'secret' => env('HUB_MBUNIE_SECRET'),
        ],
    ],

    // Public URL of Mbunie AI for the "Open Mbunie AI" link after payment.
    'mbunie_app_url' => env('MBUNIE_AI_URL', 'https://mbunie.tech'),

    // Event type => invokable handler receiving the HubInboxEvent.
    // Types not listed here are stored and acknowledged as "ignored".
    'handlers' => [
        'hub.ping' => App\Hub\Handlers\PingHandler::class,
    ],

    // "Login with MbunieHub" — EDU is the identity provider (SsoController).
    'sso' => [
        // Seconds a login code stays valid.
        'code_ttl' => 120,

        // Where each system may receive its login code. Exact match, except
        // http://127.0.0.1/… which accepts any port (desktop apps).
        'clients' => [
            'vpn' => ['mvpn://sso', 'http://127.0.0.1/sso'],
            'mchat' => ['mchart://sso', 'http://127.0.0.1/sso', 'https://chart.mbuniehub.com/sso/callback'],
            'mbunie' => [env('HUB_MBUNIE_CALLBACK', 'https://mbunie.tech/api/auth/hub/callback')],
        ],
    ],
];
