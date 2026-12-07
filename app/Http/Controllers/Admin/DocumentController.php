<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\DocumentVersion;
use App\Models\User;
use App\Services\DocumentConflict;
use App\Services\DocumentStore;
use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Services\LanguageToolClient;
use App\Services\ResearchRequestService;
use Illuminate\Http\UploadedFile;
use App\Support\DocxFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Team documents edited in the browser with WordCraft: list, open, autosave, versions, sharing. */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentStore $store) {}

    public function index(Request $request): View
    {
        return view('admin.documents.index', [
            'documents' => Document::visibleTo($request->user())->with('owner:id,name', 'lastSavedBy:id,name')->latest('updated_at')->paginate(20),
            'installed' => is_file(config('wordcraft.dir').'/index.html'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:180'],
            'file' => ['nullable', 'file', 'max:'.((int) config('wordcraft.max_upload_mb') * 1024)],
        ]);

        $upload = $request->file('file');
        $bytes = $upload ? (string) file_get_contents($upload->getRealPath()) : DocxFile::blank();
        $title = ($data['title'] ?? null) ?: ($upload ? pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME) : 'Untitled document');

        $doc = $this->store->create($request->user(), $title, $bytes, $upload ? 'upload' : 'create');

        return redirect()->route('admin.documents.show', $doc);
    }

    public function show(Request $request, Document $document): View
    {
        $this->authorizeView($request, $document);

        return view('admin.documents.show', [
            'document' => $document->load('owner:id,name'),
            'canEdit' => $document->canEdit($request->user()),
            'isOwner' => $document->roleFor($request->user()) === 'owner',
            'installed' => is_file(config('wordcraft.dir').'/index.html'),
            'shares' => $document->shares()->with('user:id,name,email')->get(),
        ]);
    }

    /** The current version's bytes for the editor. Never cached, never a public path. */
    public function file(Request $request, Document $document): Response
    {
        $this->authorizeView($request, $document);
        $version = $document->versions()->first();
        abort_unless($version, 404);

        return response($this->store->bytes($version), 200, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Document-Version' => (string) $version->version,
        ]);
    }

    /** The editor posts the .docx bytes as the raw request body. */
    public function save(Request $request, Document $document): JsonResponse
    {
        abort_unless($document->canEdit($request->user()), 403);
        $kind = $request->query('kind') === 'manual' ? 'manual' : 'autosave';
        $base = $request->query('base') !== null ? (int) $request->query('base') : null;

        try {
            $version = $this->store->save($document, $request->user(), (string) $request->getContent(), $kind, $base);
        } catch (DocumentConflict $e) {
            return response()->json(['error' => 'conflict', 'message' => $e->getMessage(), 'current_version' => $e->currentVersion], 409);
        }

        $document->refresh();

        return response()->json([
            'saved' => $version !== null,
            'version' => (int) $document->current_version,
            'size' => (int) $document->size,
            'saved_at' => $document->last_saved_at?->toIso8601String(),
        ]);
    }

    public function rename(Request $request, Document $document): RedirectResponse|JsonResponse
    {
        abort_unless($document->canEdit($request->user()), 403);
        $data = $request->validate(['title' => ['required', 'string', 'max:180']]);
        $document->update(['title' => trim($data['title'])]);

        return $request->wantsJson() ? response()->json(['title' => $document->title]) : back()->with('success', 'Renamed.');
    }

    /** Grammar and spelling for the paragraphs the editor sends. Text goes only to our own LanguageTool server. */
    public function grammar(Request $request, Document $document, LanguageToolClient $lt): JsonResponse
    {
        $this->authorizeView($request, $document);

        if (! $lt->enabled()) {
            return response()->json(['error' => 'not_configured', 'message' => 'The grammar checker is not set up on this server yet.'], 503);
        }

        $data = $request->validate([
            'language' => ['required', 'string', 'regex:/^(auto|[a-z]{2,3}(-[A-Za-z]{2,4})?)$/'],
            'blocks' => ['required', 'array', 'max:2000'],
            'blocks.*.index' => ['required', 'integer', 'min:0'],
            'blocks.*.text' => ['required', 'string'],
        ]);

        $total = collect($data['blocks'])->sum(fn ($b) => mb_strlen($b['text']));
        if ($total > (int) config('wordcraft.grammar_max_chars')) {
            return response()->json(['error' => 'too_long', 'message' => 'This document is too long to check at once. Select less text or split it.'], 422);
        }

        try {
            $issues = $lt->check($data['blocks'], $data['language']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => 'unavailable', 'message' => 'The grammar checker did not answer. Try again in a moment.'], 502);
        }

        return response()->json(['issues' => $issues, 'checked' => count($data['blocks'])]);
    }

    /** Research requests the writer can drop into a document (reference, title, customer). Needs the research-requests permission. */
    public function requests(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('research_requests.view'), 403);
        $q = trim((string) $request->query('q', ''));

        $rows = \App\Models\ResearchRequest::query()->with('user:id,name')
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
                $w->where(fn ($x) => $x->where('reference', 'like', $like)->orWhere('title', 'like', $like));
            })
            ->latest('id')->limit(15)->get();

        return response()->json($rows->map(fn ($r) => [
            'id' => $r->id,
            'reference' => $r->reference ?: 'RR-'.str_pad((string) $r->id, 5, '0', STR_PAD_LEFT),
            'title' => (string) $r->title,
            'customer' => $r->user->name ?? '',
            'type' => $r->typeLabel(),
            'level' => $r->levelLabel(),
            'field' => (string) $r->field_of_study,
        ]));
    }

    /**
     * Put a PDF made from this document on a research request as an internal note.
     * Staff only: nothing is sent to the customer and the stage does not move. Delivering is a separate, deliberate step on the request.
     */
    public function attachPdf(Request $request, Document $document, ResearchRequestService $service): JsonResponse
    {
        $this->authorizeView($request, $document);
        abort_unless($request->user()->can('research_requests.manage'), 403);

        $data = $request->validate([
            'research_request_id' => ['required', 'integer', 'exists:research_requests,id'],
            'pdf' => ['required', 'file', 'max:'.ResearchRequestFile::MAX_KB, 'extensions:pdf'],
        ]);

        $head = (string) file_get_contents($request->file('pdf')->getRealPath(), false, null, 0, 5);
        if (! str_starts_with($head, '%PDF-')) {
            return response()->json(['message' => 'That file is not a PDF.'], 422);
        }

        $rr = ResearchRequest::findOrFail($data['research_request_id']);
        $name = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $document->title).' (v'.$document->current_version.').pdf';
        $file = new UploadedFile($request->file('pdf')->getRealPath(), $name, 'application/pdf', null, true);

        $service->staffMessage($rr, $request->user(), 'PDF of the document "'.$document->title.'" (version '.$document->current_version.'). Internal: the customer cannot see this.', [$file], true);

        return response()->json(['attached' => true, 'reference' => $rr->reference, 'url' => route('admin.research-requests.show', $rr).'#messages']);
    }

    public function versions(Request $request, Document $document): JsonResponse
    {
        $this->authorizeView($request, $document);

        return response()->json($document->versions()->with('savedBy:id,name')->limit(100)->get()->map(fn (DocumentVersion $v) => [
            'version' => $v->version,
            'kind' => $v->kind,
            'size' => $v->size,
            'by' => $v->savedBy->name ?? 'Unknown',
            'at' => $v->created_at?->toIso8601String(),
            'current' => $v->version === (int) $document->current_version,
        ]));
    }

    public function download(Request $request, Document $document, int $version)
    {
        $this->authorizeView($request, $document);
        $v = $document->versions()->where('version', $version)->firstOrFail();
        $name = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $document->title).' (v'.$v->version.').docx';

        return response($this->store->bytes($v), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function restore(Request $request, Document $document, int $version): RedirectResponse
    {
        abort_unless($document->canEdit($request->user()), 403);
        $v = $document->versions()->where('version', $version)->firstOrFail();
        $this->store->restore($document, $request->user(), $v);

        return redirect()->route('admin.documents.show', $document)->with('success', 'Version '.$version.' was restored as a new version.');
    }

    public function share(Request $request, Document $document): RedirectResponse
    {
        abort_unless($document->roleFor($request->user()) === 'owner', 403);
        $data = $request->validate(['email' => ['required', 'email', 'exists:users,email'], 'role' => ['required', 'in:view,edit']]);

        $target = User::where('email', $data['email'])->firstOrFail();
        abort_unless($target->is_admin && $target->can('documents.manage'), 422, 'Only team members with document access can be added.');
        abort_if((int) $target->id === (int) $document->owner_id, 422, 'That person already owns this document.');

        DocumentShare::updateOrCreate(['document_id' => $document->id, 'user_id' => $target->id], ['role' => $data['role']]);

        return back()->with('success', $target->name.' can now '.($data['role'] === 'edit' ? 'edit' : 'view').' this document.');
    }

    public function unshare(Request $request, Document $document, DocumentShare $share): RedirectResponse
    {
        abort_unless($document->roleFor($request->user()) === 'owner' && (int) $share->document_id === (int) $document->id, 403);
        $share->delete();

        return back()->with('success', 'Access removed.');
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        abort_unless($document->roleFor($request->user()) === 'owner', 403);
        $this->store->deleteFiles($document);
        $document->delete();

        return redirect()->route('admin.documents.index')->with('success', 'Document deleted.');
    }

    private function authorizeView(Request $request, Document $document): void
    {
        abort_unless($document->canView($request->user()), 403);
    }
}
