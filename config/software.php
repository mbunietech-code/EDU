<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Software Delivery Settings
    |--------------------------------------------------------------------------
    |
    | access_minutes: how long (in minutes) the buyer can see the product key
    | and download the software file after the payment is approved. After this
    | window the delivery locks itself and the admin can re-open it manually.
    |
    */

    'access_minutes' => 20,

    'download_disk' => 'private',

    // Program files are uploaded in small pieces (see ChunkedUploadService), so this is not tied to PHP's limits.
    'max_upload_mb' => (int) env('SOFTWARE_MAX_UPLOAD_MB', 3072),
    'upload_extensions' => ['exe', 'zip', 'msi', 'rar', 'apk', 'dmg'],
];