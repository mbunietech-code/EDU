<?php

/*
| Remote support: the in-app request/consent flow, plus the address of the
| MeshCentral server that actually carries the screen and the mouse/keyboard.
|
| Deploy MeshCentral first (see deploy/meshcentral/README.md), then set:
|   MESHCENTRAL_URL=https://remote.mbuniehub.com
|   MESHCENTRAL_ASSISTANT_URL='https://remote.mbuniehub.com/meshagents?id=10006&meshid=...&ac=3'
*/

return [
    'enabled' => (bool) env('REMOTE_SUPPORT_ENABLED', true),

    'provider' => env('REMOTE_SUPPORT_PROVIDER', 'meshcentral'),

    'meshcentral_url' => env('MESHCENTRAL_URL'),

    'assistant_url' => env('MESHCENTRAL_ASSISTANT_URL', env('MESHCENTRAL_URL')
        ? rtrim((string) env('MESHCENTRAL_URL'), '/').'/assistant'
        : null),

    // How long a request link stays usable before it closes itself.
    'session_minutes' => (int) env('REMOTE_SUPPORT_SESSION_MINUTES', 30),
];
