<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Support\DocxFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Creates documents and keeps every save as a numbered version on the private disk. */
class DocumentStore
{
    public function create(User $owner, string $title, string $bytes, string $kind = 'create', ?int $researchRequestId = null): Document
    {
        $this->assertDocx($bytes);

        return DB::transaction(function () use ($owner, $title, $bytes, $kind, $researchRequestId) {
            $doc = Document::create([
                'owner_id' => $owner->id,
                'research_request_id' => $researchRequestId,
                'title' => mb_substr(trim($title) !== '' ? trim($title) : 'Untitled document', 0, 180),
            ]);
            $this->writeVersion($doc, $owner, $bytes, $kind);

            return $doc->refresh();
        });
    }

    /**
     * Save new bytes as the next version. $baseVersion is the version the editor started from: when somebody
     * else saved in between, the save is refused (409) instead of silently overwriting their work.
     * An autosave identical to the current version changes nothing.
     */
    public function save(Document $doc, User $user, string $bytes, string $kind, ?int $baseVersion): ?DocumentVersion
    {
        $this->assertDocx($bytes);

        return DB::transaction(function () use ($doc, $user, $bytes, $kind, $baseVersion) {
            $locked = Document::whereKey($doc->id)->lockForUpdate()->firstOrFail();

            if ($baseVersion !== null && $baseVersion !== (int) $locked->current_version) {
                throw new DocumentConflict($locked->current_version);
            }

            $current = $locked->versions()->first();
            if ($current && hash_equals($current->sha256, hash('sha256', $bytes))) {
                return null; // nothing changed
            }

            $version = $this->writeVersion($locked, $user, $bytes, $kind);
            $this->pruneAutosaves($locked);

            return $version;
        });
    }

    public function restore(Document $doc, User $user, DocumentVersion $from): DocumentVersion
    {
        $bytes = Storage::disk(Document::DISK)->get($from->path);

        return $this->save($doc, $user, $bytes, 'restore', null) ?? $doc->versions()->first();
    }

    public function bytes(DocumentVersion $version): string
    {
        return (string) Storage::disk(Document::DISK)->get($version->path);
    }

    public function deleteFiles(Document $doc): void
    {
        Storage::disk(Document::DISK)->deleteDirectory('documents/'.$doc->id);
    }

    private function writeVersion(Document $doc, User $user, string $bytes, string $kind): DocumentVersion
    {
        $number = (int) $doc->current_version + 1;
        $path = 'documents/'.$doc->id.'/v'.$number.'.docx';
        Storage::disk(Document::DISK)->put($path, $bytes);

        $version = DocumentVersion::create([
            'document_id' => $doc->id,
            'version' => $number,
            'kind' => $kind,
            'path' => $path,
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'saved_by' => $user->id,
            'created_at' => now(),
        ]);

        $doc->forceFill([
            'current_version' => $number,
            'size' => strlen($bytes),
            'last_saved_at' => now(),
            'last_saved_by' => $user->id,
        ])->save();

        return $version;
    }

    /** Keep the newest few autosaves; manual saves, uploads and restores are never removed. */
    private function pruneAutosaves(Document $doc): void
    {
        $keep = (int) config('wordcraft.keep_autosaves', 10);
        $old = $doc->versions()->where('kind', 'autosave')->skip($keep)->take(500)->get();
        foreach ($old as $v) {
            Storage::disk(Document::DISK)->delete($v->path);
            $v->delete();
        }
    }

    private function assertDocx(string $bytes): void
    {
        $max = (int) config('wordcraft.max_upload_mb', 25) * 1024 * 1024;
        if (strlen($bytes) > $max) {
            throw ValidationException::withMessages(['file' => 'The document is larger than '.config('wordcraft.max_upload_mb').' MB.']);
        }
        if (! DocxFile::isDocx($bytes)) {
            throw ValidationException::withMessages(['file' => 'This is not a valid Word (.docx) document.']);
        }
    }
}
