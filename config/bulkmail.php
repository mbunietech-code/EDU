<?php

return [

    // Emails sent each minute across all campaigns. The mail server limits how
    // many may go out per hour, so a campaign is spread over time on purpose:
    // 2 a minute is 120 an hour.
    'per_minute' => (int) env('BULK_MAIL_PER_MINUTE', 2),

    // The most people one campaign may reach.
    'max_recipients' => 5000,

    // Rolling 24-hour cap across all bulk campaigns. Keeps room in the Hostinger
    // mailbox allowance for registration verification codes and password resets.
    'daily_cap' => (int) env('BULK_MAIL_DAILY_CAP', 50),
];
