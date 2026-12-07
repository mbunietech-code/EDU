<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * The one way pictures enter the server: every uploaded image is stored as a small WebP file.
 * It is re-encoded (so nothing hidden in the original survives), turned upright using its
 * EXIF tag, capped to a longest side and saved at a modest quality. A phone photo of 4 MB
 * ends up around 30 to 120 KB. If the file is not a readable picture the upload is refused;
 * the original bytes are never kept.
 */
class ImageStore
{
    /** Pictures larger than this many pixels are refused (decoding them would exhaust memory). */
    private const MAX_PIXELS = 40_000_000;

    private const ALLOWED = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP, IMAGETYPE_BMP, 19 /* IMAGETYPE_AVIF */];

    /** Validation rule for an optional image upload field. */
    public static function rule(int $maxKb = 8192): array
    {
        return ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:'.$maxKb];
    }

    /**
     * Store an uploaded picture as WebP and return its path on $disk.
     *
     * @param  int  $maxSide  longest side in pixels
     * @param  int  $quality  WebP quality 1 to 100
     * @param  bool  $square  crop to the centre square (faces, avatars)
     */
    public static function store(UploadedFile $file, string $disk, string $dir, int $maxSide = 1600, int $quality = 78, bool $square = false, string $field = 'image'): string
    {
        $path = trim($dir, '/').'/'.bin2hex(random_bytes(12)).'.webp';
        Storage::disk($disk)->put($path, self::encode($file, $maxSide, $quality, $square, $field), $disk === 'public' ? 'public' : []);

        return $path;
    }

    /** The WebP bytes for an uploaded picture. @throws ValidationException when it is not a usable picture */
    public static function encode(UploadedFile $file, int $maxSide = 1600, int $quality = 78, bool $square = false, string $field = 'image'): string
    {
        $fail = fn (string $m) => ValidationException::withMessages([$field => $m]);

        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromstring')) {
            throw $fail('Pictures cannot be processed on this server (the GD image extension is missing).');
        }

        $bytes = (string) @file_get_contents((string) $file->getRealPath());
        $info = $bytes !== '' ? @getimagesizefromstring($bytes) : false;

        if ($info === false || ! in_array($info[2], self::ALLOWED, true)) {
            throw $fail('The file must be a JPEG, PNG, WebP, GIF, BMP or AVIF picture (SVG and HEIC are not accepted).');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw $fail('This picture is too large. Please use a smaller one.');
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            throw $fail('The picture could not be read.');
        }

        $src = self::upright($src, $bytes, (int) $info[2]);
        $w = imagesx($src);
        $h = imagesy($src);

        // Crop (square) and/or shrink in one resample.
        [$sx, $sy, $sw, $sh] = $square ? [(int) (($w - min($w, $h)) / 2), (int) (($h - min($w, $h)) / 2), min($w, $h), min($w, $h)] : [0, 0, $w, $h];
        $scale = min(1, $maxSide / max($sw, $sh));
        $dw = max(1, (int) round($sw * $scale));
        $dh = max(1, (int) round($sh * $scale));

        $dst = imagecreatetruecolor($dw, $dh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $dw, $dh, $sw, $sh);

        ob_start();
        $ok = imagewebp($dst, null, $quality);
        $out = (string) ob_get_clean();

        if (! $ok || $out === '') {
            throw $fail('The picture could not be saved. Please try another one.');
        }

        return $out;
    }

    /** Rotate a phone photo upright from its EXIF Orientation tag. */
    private static function upright(\GdImage $img, string $bytes, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $img;
        }

        try {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $bytes);
            rewind($stream);
            $exif = @exif_read_data($stream);
            fclose($stream);
            $angle = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };

            if ($angle !== 0 && ($rot = imagerotate($img, $angle, 0)) !== false) {
                return $rot;
            }
        } catch (\Throwable) {
            // keep the picture as it is
        }

        return $img;
    }
}
