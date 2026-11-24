<?php

namespace App\Finance\Services;

use App\Finance\Models\Attachment;
use App\Finance\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Supporting documents (receipts, contracts, filing evidence) on the private disk. */
class AttachmentService
{
    public const RULE = ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp,csv,txt,xlsx,docx'];

    public function store(Model $owner, ?UploadedFile $file): ?Attachment
    {
        if (! $file) {
            return null;
        }
        $type = $owner::ATTACH_TYPE;
        $name = Str::random(32).'.'.strtolower($file->getClientOriginalExtension() ?: 'bin');
        $path = $file->storeAs("finance/{$type}/{$owner->getKey()}", $name, 'local');

        $att = Attachment::create([
            'attachable_type' => $type,
            'attachable_id' => $owner->getKey(),
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 250),
            'mime' => $file->getClientMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by' => auth()->id(),
        ]);
        Audit::log('attachment.added', $owner, 'Document attached: '.$att->original_name);

        return $att;
    }
}
