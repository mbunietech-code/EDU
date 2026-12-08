<?php

return [

    /*
    | Secret part of the gateway callback URLs. Set a long random value and use
    | it when registering callback URLs on the AzamPay / ClickPesa dashboards:
    |   https://YOUR-DOMAIN/api/payments/callback/azampay/{PAYMENT_CALLBACK_TOKEN}
    |   https://YOUR-DOMAIN/api/payments/callback/clickpesa/{PAYMENT_CALLBACK_TOKEN}
    | Abliner and Snippe get their callback URL with every payment request.
    */
    'callback_token' => env('PAYMENT_CALLBACK_TOKEN'),

    // A push with no answer after this many minutes is shown as expired.
    'pending_timeout_minutes' => (int) env('PAYMENT_PENDING_TIMEOUT', 10),

    'gateways' => [

        'azampay' => [
            'label' => 'AzamPay',
            'enabled' => (bool) env('AZAMPAY_ENABLED', false),
            'environment' => env('AZAMPAY_ENV', 'sandbox'), // sandbox | live
            'app_name' => env('AZAMPAY_APP_NAME'),
            'client_id' => env('AZAMPAY_CLIENT_ID'),
            'client_secret' => env('AZAMPAY_CLIENT_SECRET'),
            'api_key' => env('AZAMPAY_API_KEY'),
            'urls' => [
                'sandbox' => [
                    'auth' => 'https://authenticator-sandbox.azampay.co.tz',
                    'checkout' => 'https://sandbox.azampay.co.tz',
                ],
                'live' => [
                    'auth' => 'https://authenticator.azampay.co.tz',
                    'checkout' => 'https://checkout.azampay.co.tz',
                ],
            ],
            // Network shown to the customer => AzamPay "provider" value.
            'networks' => [
                'Mpesa' => 'Vodacom M-Pesa',
                'Tigo' => 'Mixx by Yas (Tigo Pesa)',
                'Airtel' => 'Airtel Money',
                'Halopesa' => 'Halopesa',
                'Azampesa' => 'AzamPesa',
            ],
        ],

        'paypal' => [
            'label' => 'PayPal',
            'enabled' => (bool) env('PAYPAL_ENABLED', false),
            'mode' => env('PAYPAL_MODE', 'sandbox'), // sandbox | live
            'client_id' => env('PAYPAL_CLIENT_ID'),
            'client_secret' => env('PAYPAL_CLIENT_SECRET'),
            'currency' => env('PAYPAL_CURRENCY', 'USD'), // PayPal does not accept TZS
            'urls' => [
                'sandbox' => 'https://api-m.sandbox.paypal.com',
                'live' => 'https://api-m.paypal.com',
            ],
            // Customers may take a while on PayPal's page before approving.
            'timeout_minutes' => 180,
        ],

        'clickpesa_card' => [
            'label' => 'Card (Visa / Mastercard)',
            // Uses the ClickPesa keys and webhook below; needs ClickPesa KYC.
            'enabled' => (bool) env('CLICKPESA_CARD_ENABLED', false),
            'timeout_minutes' => 60,
            'poll_seconds' => 45,
        ],

        'clickpesa_billpay' => [
            // Control numbers; on whenever ClickPesa mobile money is on. Each
            // network is switched under Payment methods → Checkout order.
            'label' => 'ClickPesa Bill-Pay',
            'timeout_minutes' => 1380,
            'poll_seconds' => 45,
        ],

        'snippe_card' => [
            'label' => 'Card (Visa / Mastercard)',
            // Uses a Snippe API key; no OAuth token, no callback URL to
            // register (sent with every payment request instead).
            'enabled' => (bool) env('SNIPPE_CARD_ENABLED', false),
            'base_url' => env('SNIPPE_BASE_URL', 'https://api.snippe.sh'),
            'api_key' => env('SNIPPE_API_KEY'),
            // Billing details Snippe requires but checkout does not ask the
            // customer for; set your business address here.
            'billing_address' => env('SNIPPE_BILLING_ADDRESS', 'N/A'),
            'billing_city' => env('SNIPPE_BILLING_CITY', 'Dar es Salaam'),
            'billing_state' => env('SNIPPE_BILLING_STATE', 'DSM'),
            'billing_postcode' => env('SNIPPE_BILLING_POSTCODE', '00000'),
            'timeout_minutes' => 60,
            'poll_seconds' => 45,
        ],

        'abliner' => [
            'label' => 'Abliner',
            // Mobile money push (USSD) in TZS. Shares the API key and webhook
            // secret with abliner_card below. There is no sandbox: tests use
            // real money (minimum TZS 500).
            'enabled' => (bool) env('ABLINER_ENABLED', false),
            'base_url' => env('ABLINER_BASE_URL', 'https://abliner.net/api/v1'),
            'api_key' => env('ABLINER_API_KEY'),
            // whsec_... : signs requests to Abliner and verifies its webhooks.
            'webhook_secret' => env('ABLINER_WEBHOOK_SECRET'),
            'timeout_minutes' => 10,
            'poll_seconds' => 10,
        ],

        'abliner_card' => [
            'label' => 'Card (Visa / Mastercard)',
            // Uses the Abliner keys above. Cards are charged in USD
            // (minimum USD 0.50) on Abliner's hosted page.
            'enabled' => (bool) env('ABLINER_CARD_ENABLED', false),
            'timeout_minutes' => 60,
            'poll_seconds' => 20,
        ],

        'clickpesa' => [
            'label' => 'ClickPesa',
            'enabled' => (bool) env('CLICKPESA_ENABLED', false),
            'base_url' => env('CLICKPESA_BASE_URL', 'https://api.clickpesa.com/third-parties'),
            'client_id' => env('CLICKPESA_CLIENT_ID'),
            'api_key' => env('CLICKPESA_API_KEY'),
            // Only if "checksum" is switched on in the ClickPesa dashboard.
            'checksum_key' => env('CLICKPESA_CHECKSUM_KEY'),
            // Before KYC ClickPesa allows only 100 API calls a day, so poll
            // slowly and rely on the webhook.
            'poll_seconds' => 45,
        ],

    ],

];
