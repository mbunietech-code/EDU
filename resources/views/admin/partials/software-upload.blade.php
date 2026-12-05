{{--
    Program file of a product or tool, uploaded in pieces (learnChunkUploader) before the form is saved.

    @include('admin.partials.software-upload', [
        'route' => 'admin.software-files.chunked',          // or admin.tool-files.chunked
        'pathName' => 'software_file_path', 'nameName' => 'software_filename',
        'inputId' => 'software_file',
        'current' => $product->software_filename ?? null,   // file already saved
        'removable' => false,                               // sends remove_file=1 (tools)
    ])
--}}
@php
    $rules = app(\App\Services\Learning\ChunkedUploadService::class)->limits()['purposes']['software'];
    $current = $current ?? null;
    $removable = $removable ?? false;
    $maxLabel = $rules['max_bytes'] >= 1073741824 ? rtrim(rtrim(number_format($rules['max_bytes'] / 1073741824, 1), '0'), '.').' GB' : number_format($rules['max_bytes'] / 1048576).' MB';

    // The form came back with an error: keep the file that is already on the server, never upload it twice.
    $existing = null;
    $kept = (string) old($pathName);
    if (preg_match('#\A(?:software|tools)/([A-Za-z0-9]{40})\.[a-z0-9]+\z#', $kept, $match)) {
        $disk = \Illuminate\Support\Facades\Storage::disk(config('software.download_disk', 'private'));
        if ($disk->exists($kept)) {
            $existing = ['token' => $match[1], 'name' => (string) old($nameName), 'size' => $disk->size($kept), 'result' => ['path' => $kept, 'filename' => (string) old($nameName)]];
        }
    }

    $config = [
        'initUrl' => route($route.'.init'),
        'chunkUrl' => route($route.'.chunk', '__TOKEN__'),
        'completeUrl' => route($route.'.complete', '__TOKEN__'),
        'abortUrl' => route($route.'.abort', '__TOKEN__'),
        'purpose' => 'software',
        'maxBytes' => $rules['max_bytes'],
        'extensions' => $rules['extensions'],
        'existing' => $existing,
    ];
@endphp
<div x-data="{ removed: false }">
    <div x-data="learnChunkUploader(@js($config))" class="mt-1 space-y-2">
        <input type="hidden" name="{{ $pathName }}" :value="result?.path ?? ''">
        <input type="hidden" name="{{ $nameName }}" :value="result?.filename ?? ''">
        @if ($removable)
            <input type="hidden" name="remove_file" :value="removed && !result ? 1 : 0">
        @endif

        <input id="{{ $inputId }}" type="file" x-ref="picker" accept="{{ '.'.implode(',.', $rules['extensions']) }}"
            :disabled="['reading', 'uploading', 'paused', 'completing'].includes(status)"
            class="block w-full text-sm text-gray-500 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-gray-700 hover:file:bg-gray-200"
            @change="choose($event.target.files[0]); $event.target.value = ''">
        <p class="text-xs text-gray-400">{{ strtoupper(implode(', ', $rules['extensions'])) }} up to {{ $maxLabel }}. It uploads in small pieces; keep this page open until it finishes, then save.</p>

        @if ($current)
            <p x-show="status === 'idle'" class="text-xs text-gray-700">
                <span x-show="!removed">Current file: <span class="font-medium">{{ $current }}</span></span>
                <span x-show="removed" x-cloak>The current file will be removed when you save.</span>
                @if ($removable)
                    <button type="button" class="ml-1 font-medium text-red-600 hover:text-red-800" @click="removed = !removed" x-text="removed ? 'Keep it' : 'Remove'"></button>
                @endif
            </p>
        @endif

        <div x-show="status !== 'idle'" x-cloak class="rounded-lg border border-gray-200 bg-white p-3">
            <p class="truncate text-sm font-medium text-gray-900"><span x-text="fileName"></span> <span class="font-normal text-gray-500" x-text="fileSize ? sizeLabel(fileSize) : ''"></span></p>
            <div class="mt-1 text-xs text-gray-600" aria-live="polite">
                <p x-show="status === 'reading'">Preparing…</p>
                <p x-show="status === 'uploading'">
                    Uploading <span x-text="percent + '%'"></span><span x-show="speed > 0">, <span x-text="speedLabel()"></span>, <span x-text="etaLabel()"></span> left</span>
                    <span x-show="retrying">(connection problem, retrying)</span>
                </p>
                <p x-show="status === 'paused'">Paused at <span x-text="percent + '%'"></span></p>
                <p x-show="status === 'completing'">Checking the file…</p>
                <p x-show="status === 'done'">Uploaded. Save the form to attach it.</p>
                <p x-show="status === 'error'" class="text-red-700" role="alert" x-text="error"></p>
            </div>
            <div x-show="['uploading', 'paused', 'completing'].includes(status)" class="mt-2 h-2 w-full overflow-hidden rounded-full bg-gray-200">
                <div class="h-full rounded-full bg-gray-900" :style="'width:' + percent + '%'"></div>
            </div>
            <div class="mt-2 flex gap-3 text-xs font-medium">
                <button type="button" x-show="status === 'uploading'" @click="pause()" class="text-gray-700 hover:text-gray-900">Pause</button>
                <button type="button" x-show="status === 'paused'" @click="resume()" class="text-gray-700 hover:text-gray-900">Resume</button>
                <button type="button" x-show="status === 'error' && canRetry" @click="retry()" class="text-gray-700 hover:text-gray-900">Try again</button>
                <button type="button" x-show="status !== 'completing'" @click="cancel()" class="text-red-600 hover:text-red-800" x-text="status === 'done' ? 'Remove' : 'Cancel'"></button>
            </div>
        </div>
        <p x-show="blockedMessage" x-cloak class="text-xs text-red-700" x-text="blockedMessage"></p>
    </div>
</div>
