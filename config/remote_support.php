<?php

/*
| Remote support: the in-app request/consent flow, plus the address of the
| MeshCentral server that actually carries the screen and the mouse/keyboard.
|
| Deploy MeshCentral first (see deploy/meshcentral/README.md), then set:
|   MESHCENTRAL_URL=https://remote.mbuniehub.com
|   MESHCENTRAL_ASSISTANT_URL='https://remote.mbuniehub.com/meshagents?id=10006&meshid=...&ac=3'
|   MESHCENTRAL_SIGNER_SECRET=...   (the same value as the signer on the VPS)
*/

return [
    'enabled' => (bool) env('REMOTE_SUPPORT_ENABLED', true),

    'provider' => env('REMOTE_SUPPORT_PROVIDER', 'meshcentral'),

    'meshcentral_url' => env('MESHCENTRAL_URL'),

    'assistant_url' => env('MESHCENTRAL_ASSISTANT_URL', env('MESHCENTRAL_URL')
        ? rtrim((string) env('MESHCENTRAL_URL'), '/').'/assistant'
        : null),

    // The Mac installer (a zip with MeshAgent.pkg and Uninstall.command) for the
    // same device group. Worked out from the Windows link unless set by hand.
    'mac_url' => env('MESHCENTRAL_MAC_URL', preg_match('#/meshagents\?id=10006&meshid=#', (string) env('MESHCENTRAL_ASSISTANT_URL'))
        ? preg_replace(['#/meshagents\?id=10006&#', '#&ac=\d+#'], ['/meshosxagent?id=10005&', ''], (string) env('MESHCENTRAL_ASSISTANT_URL'))
        : null),

    // In-app screen: the VPS signer that issues one-time MeshCentral logins, and
    // the secret shared with it. Without the secret, admins are sent to MeshCentral.
    'signer_url' => env('MESHCENTRAL_SIGNER_URL', env('MESHCENTRAL_URL')
        ? rtrim((string) env('MESHCENTRAL_URL'), '/').'/mbunie-signer/token'
        : null),

    'signer_secret' => env('MESHCENTRAL_SIGNER_SECRET'),

    // How long a request link stays usable before it closes itself.
    'session_minutes' => (int) env('REMOTE_SUPPORT_SESSION_MINUTES', 30),
];
