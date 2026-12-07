<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ResearchFileAnnotation;
use App\Models\ResearchFileViewLog;
use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Services\ResearchRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * View-only reader for drafts and final work. The customer reads the pages in the
 * browser (watermarked, no download button) and pins "change this here" notes on
 * them. Notes are sent to the team as one revision request. The real download
 * stays locked until the request is completed (see ResearchRequestFile::customerMayDownload).
 */
class ResearchFileViewerController extends Controller
{
    public function __construct(protected ResearchRequestService $service)
    {
    }

    public function show(Request $request, ResearchRequest $researchRequest, ResearchRequestFile $file): View
    {
        $rr = $this->ownedFile($request, $researchRequest, $file);
        ResearchFileViewLog::record($request, $file, 'open');

        return view('user.research-requests.viewer', [
            'rr' => $rr,
            'file' => $file,
            'user' => $request->user(),
            'isPdf' => $file->extension() === 'pdf',
            'canAnnotate' => $rr->isActive() && $file->isDeliverable(),
            'canDownload' => $file->customerMayDownload($rr),
        ]);
    }

    /** The PDF bytes for the reader only: never as a page the browser opens directly. */
    public function stream(Request $request, ResearchRequest $researchRequest, ResearchRequestFile $file)
    {
        $this->ownedFile($request, $researchRequest, $file);
        abort_unless($file->extension() === 'pdf', 415);

        // Only the reader's own fetch() may call this: a typed-in address or a new tab is refused.
        $dest = $request->header('Sec-Fetch-Dest');
        if ($request->header('X-Secure-Viewer') !== '1' || ($dest !== null && $dest !== 'empty')) {
            ResearchFileViewLog::record($request, $file, 'blocked');
            abort(403);
        }

        ResearchFileViewLog::record($request, $file, 'stream');

        return Storage::disk(ResearchRequestFile::DISK)->response($file->path, 'view.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /** The reader reports blocked actions (copy, print, screenshot key) so the team can see them. */
    public function event(Request $request, ResearchRequest $researchRequest, ResearchRequestFile $file): JsonResponse
    {
        $this->ownedFile($request, $researchRequest, $file);
        $action = (string) $request->input('action');
        if (in_array($action, ['copy_attempt', 'print_attempt', 'screenshot_key', 'save_attempt'], true)) {
            ResearchFileViewLog::record($request, $file, $action);
        }

        return response()->json(['ok' => true]);
    }

    public function annotations(Request $request, ResearchRequest $researchRequest, ResearchRequestFile $file): JsonResponse
    {
        $this->ownedFile($request, $researchRequest, $file);

        return response()->json([
            'data' => ResearchFileAnnotation::where('research_request_file_id', $file->id)
                ->where('user_id', $request->user()->id)->orderBy('page')->orderBy('id')->get()
                ->map(fn (ResearchFileAnnotation $a) => $this->shape($a)),
        ]);
    }

    public function storeAnnotation(Request $request, ResearchRequest $researchRequest, ResearchRequestFile $file): JsonResponse
    {
        $rr = $this->ownedFile($request, $researchRequest, $file);
        abort_unless($rr->isActive() && $file->isDeliverable(), 422, 'Notes can only be added while the work is open.');

        $data = $request->validate([
            'page' => ['required', 'integer', 'min:1', 'max:5000'],
            'x_pct' => ['required', 'numeric', 'between:0,100'],
            'y_pct' => ['required', 'numeric', 'between:0,100'],
            'body' => ['required', 'string', 'min:2', 'max:1000'],
        ]);

        $a = ResearchFileAnnotation::create($data + [
            'research_request_id' => $rr->id,
            'research_request_file_id' => $file->id,
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->shape($a)], 201);
    }

    public function destroyAnnotation(Request $request, ResearchRequest $researchRequest, ResearchRequestFile $file, ResearchFileAnnotation $annotation): JsonResponse
    {
        $this->ownedFile($request, $researchRequest, $file);
        abort_unless((int) $annotation->research_request_file_id === (int) $file->id && (int) $annotation->user_id === (int) $request->user()->id, 404);
        abort_if($annotation->sent_at !== null, 422, 'This note was already sent to the team.');
        $annotation->delete();

        return response()->json(['ok' => true]);
    }

    /** Bundle every unsent note on this request into one revision request for the team. */
    public function sendAnnotations(Request $request, ResearchRequest $researchRequest): RedirectResponse|JsonResponse
    {
        abort_unless($researchRequest->isOwnedBy($request->user()), 404);

        $notes = ResearchFileAnnotation::with('file:id,original_name')
            ->where('research_request_id', $researchRequest->id)
            ->where('user_id', $request->user()->id)
            ->whereNull('sent_at')
            ->orderBy('research_request_file_id')->orderBy('page')->orderBy('id')
            ->get();

        if ($notes->isEmpty()) {
            return response()->json(['message' => 'Add at least one note on the document first.'], 422);
        }

        $lines = $notes->map(fn (ResearchFileAnnotation $n) => sprintf(
            '• %s, page %d (%d%% across, %d%% down): %s',
            $n->file?->original_name ?? 'file', $n->page, round($n->x_pct), round($n->y_pct), trim($n->body)
        ))->all();

        $this->service->requestRevision($researchRequest, $request->user(), Str::limit(implode("\n", $lines), 4900, '…'));
        ResearchFileAnnotation::whereIn('id', $notes->pluck('id'))->update(['sent_at' => now()]);

        return response()->json([
            'message' => 'Your changes were sent to the team ('.$notes->count().' note'.($notes->count() === 1 ? '' : 's').').',
            'redirect' => route('user.research-requests.show', $researchRequest).'#messages',
        ]);
    }

    private function ownedFile(Request $request, ResearchRequest $rr, ResearchRequestFile $file): ResearchRequest
    {
        abort_unless($rr->isOwnedBy($request->user()), 404);
        abort_unless((int) $file->research_request_id === (int) $rr->id && ! $file->is_internal, 404);
        abort_unless(Storage::disk(ResearchRequestFile::DISK)->exists($file->path), 404, 'This file is no longer on the server.');

        return $rr;
    }

    private function shape(ResearchFileAnnotation $a): array
    {
        return [
            'id' => $a->id, 'page' => $a->page, 'x' => $a->x_pct, 'y' => $a->y_pct,
            'body' => $a->body, 'sent' => $a->sent_at !== null,
        ];
    }
}
