<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ManagesOwnNotifications;
use App\Http\Controllers\Controller;

class NotificationController extends Controller
{
    use ManagesOwnNotifications;

    protected function side(): string
    {
        return 'admin';
    }

    protected function perPage(): int
    {
        return 20;
    }
}
