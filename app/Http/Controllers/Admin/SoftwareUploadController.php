<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ToolDownload;
use App\Services\Learning\ChunkedUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Program files for products and tools, uploaded in small pieces so that a file of a few GB gets through
 * shared hosting. A finished upload is moved to the private disk as {software|tools}/{token}.{ext}; the
 * form then saves that path, as it did with the old single-request upload.
 */
class SoftwareUploadController extends Controller
{
    public function __construct(protected ChunkedUploadService $uploads)
    {
    }

    public function init(Request $request): JsonResponse
    {
        $data = $request->validate(['filename' => ['required', 'string', 'max:255'], 'size' => ['required', 'integer', 'min:1']]);

        return response()->json([
            'token' => $this->uploads->init($request->user(), 'software', $data['filename'], (int) $data['size']),
            'chunk_bytes' => $this->uploads->limits()['chunk_bytes'],
        ], 201);
    }

    public function chunk(Request $request, string $token): JsonResponse
    {
        $maxKb = (int) ceil(($this->uploads->limits()['chunk_bytes'] + 65536) / 1024);
        $data = $request->validate(['index' => ['required', 'integer', 'min:0', 'max:10000000'], 'chunk' => ['required', 'file', 'max:'.$maxKb]]);

        return response()->json($this->uploads->appendChunk($request->user(), $token, (int) $data['index'], $request->file('chunk')));
    }

    /** → {token, path, filename, size}. Safe to repeat when the first answer was lost. */
    public function complete(Request $request, string $token): JsonResponse
    {
        $done = $this->uploads->complete($request->user(), $token);
        $path = $this->folder($request).'/'.$token.'.'.Str::lower(pathinfo($done['original_name'], PATHINFO_EXTENSION));
        $disk = $this->disk();

        if (! $disk->exists($path)) {
            $source = $this->uploads->resolveCompleted($request->user(), $token, 'software');
            $disk->makeDirectory($this->folder($request));

            if (! @rename($source['absolute_path'], $disk->path($path))) {
                throw ValidationException::withMessages(['upload_token' => 'The file could not be saved. Check the free disk space and try again.']);
            }
        }

        return response()->json(['token' => $token, 'path' => $path, 'filename' => $done['original_name'], 'size' => $done['size']]);
    }

    /** Cancel, or take back a finished file that no product or tool was saved with. */
    public function abort(Request $request, string $token): Response
    {
        $this->uploads->abort($request->user(), $token);

        foreach (config('software.upload_extensions', []) as $extension) {
            $path = $this->folder($request).'/'.$token.'.'.$extension;

            if ($this->disk()->exists($path)
                && ! Product::query()->where('software_file', $path)->exists()
                && ! ToolDownload::query()->where('file_path', $path)->exists()) {
                $this->disk()->delete($path);
            }
        }

        return response()->noContent();
    }

    private function folder(Request $request): string
    {
        return $request->routeIs('admin.tool-files.*') ? 'tools' : 'software';
    }

    private function disk()
    {
        return Storage::disk(config('software.download_disk', 'private'));
    }
}
