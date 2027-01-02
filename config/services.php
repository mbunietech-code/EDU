<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Inbound Finance API used by HR and Digital Marketing (X-Finance-Key).
    'finance' => [
        'url' => env('FINANCE_API_URL', env('APP_URL').'/api/finance/v1'),
        'key' => env('FINANCE_API_KEY'),
    ],

    /*
    | Firebase Cloud Messaging — push notifications for the MHub app.
    | credentials: path to the service-account JSON (Project settings ->
    | Service accounts -> Generate new private key). project_id is read from
    | that file when not set here.
    */
    'fcm' => [
        'enabled' => env('FCM_ENABLED', true),
        'credentials' => env('FCM_CREDENTIALS', storage_path('app/firebase/service-account.json')),
        'project_id' => env('FCM_PROJECT_ID'),
    ],

    // Web Push (VAPID) for "ring this computer" call devices. Leave the keys
    // empty to have one pair created in storage/app/webpush/vapid.json.
    'webpush' => [
        'enabled' => env('WEBPUSH_ENABLED', true),
        'public_key' => env('WEBPUSH_PUBLIC_KEY'),
        'private_key' => env('WEBPUSH_PRIVATE_KEY'),
    ],

    /*
    | Mbunie VPN control plane (vpn.mbuniehub.com). partner_secret must equal
    | EDUHUB_PARTNER_SECRET on the VPN side; it signs every partner API call.
    */
    'mvpn' => [
        'url' => rtrim((string) env('MVPN_URL', 'https://vpn.mbuniehub.com'), '/'),
        'partner_secret' => env('MVPN_PARTNER_SECRET'),
        'timeout' => (int) env('MVPN_TIMEOUT', 20),
        'download_android' => env('MVPN_DOWNLOAD_ANDROID', 'https://vpn.mbuniehub.com/storage/downloads/Mbunie-VPN-1.0.13.apk'),
        'download_windows' => env('MVPN_DOWNLOAD_WINDOWS', 'https://vpn.mbuniehub.com/storage/downloads/Mbunie-VPN-Setup-1.0.13.exe'),
        // Mbunie VPN is sold on its own site: every VPN link here leads to this page.
        'store_url' => env('MVPN_STORE_URL', 'https://vpn.mbuniehub.com/download'),
    ],

    // Sign-in bridge to the MbunieTech website; the secret is shared with it.
    'mbunietech' => [
        'url' => rtrim((string) env('SSO_MT_URL', 'https://mt.co.tz'), '/'),
        'secret' => env('SSO_SHARED_SECRET', ''),
        'files_url' => env('SSO_FILES_URL', 'https://file.mt.co.tz/auth/sso'),
        'chat_url' => env('SSO_CHAT_URL', 'https://chart.mbunie.tech/auth/sso'),
    ],

];
