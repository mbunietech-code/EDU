<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/** A face photo: a 400 px centre square, always WebP (see ImageStore). */
class ProfilePhoto
{
    public const MAX_KB = 6144;

    public static function rule(): array
    {
        return ImageStore::rule(self::MAX_KB);
    }

    /** @return string the stored path on $disk */
    public static function store(UploadedFile $file, string $disk, string $dir, string $field = 'photo'): string
    {
        return ImageStore::store($file, $disk, $dir, maxSide: 400, quality: 80, square: true, field: $field);
    }
}
