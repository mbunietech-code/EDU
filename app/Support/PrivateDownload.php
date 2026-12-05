<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Sends a paid file from the private disk. Large installers need it sent as a file (size known, so the
 * browser shows progress and can resume a broken download) and without PHP's time limit cutting it off.
 */
class PrivateDownload
{
    public static function send(string $disk, string $path, ?string $name = null): BinaryFileResponse
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        return response()->download(Storage::disk($disk)->path($path), $name ?: basename($path))->setPrivate();
    }
}
