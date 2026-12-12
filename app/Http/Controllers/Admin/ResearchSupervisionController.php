<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ResearchRequest;
use App\Models\ResearchRequestFile;
use App\Models\ResearchRequestMessage;
use App\Models\ResearchRequestStage;
use App\Services\ResearchRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The instructor's side of a research request: only the work assigned to them
 * (404 otherwise), from start to finish, without ever showing who the student
 * is. Price, assignment, cancelling and deleting stay with the coordinators.
 */
class ResearchSupervisionController extends Controller
{
    public function __construct(protected ResearchRequestService $service)
    {
    }

    public function index(Request $request): View
    {
        $requests = ResearchRequest::query()->where('assigned_to', $request->user()->id)
            ->with(['stage', 'user:id,name,email'])
            ->workOrder()
            ->paginate(20);

        return view('admin.research-supervision.index', [
            'requests' => $requests,
            'unseenIds' => ResearchRequest::query()->where('assigned_to', $request->user()->id)->needsAdminAttention()->pluck('id')->all(),
        ]);
    }

    public function show(Request $request, ResearchRequest $researchRequest): View
    {
        $rr = $this->mine($request, $researchRequest);
        $this->service->markSeenByStaff($rr);
        $rr->load(['user:id,name,email', 'stage', 'messages.user:id,name', 'messages.files', 'files']);

        return view('admin.research-supervision.show', [
            'rr' => $rr,
            'stages' => $this->stages(),
        ]);
    }

    public function message(Request $request, ResearchRequest $researchRequest): RedirectResponse
    {
        $rr = $this->mine($request, $researchRequest);
        $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'internal' => ['nullable', 'boolean'],
            'reply_to_id' => ['nullable', 'integer'],
            'files' => ['nullable', 'array', 'max:'.ResearchRequestFile::MAX_FILES],
            'files.*' => ResearchRequestFile::rule(),
        ]);
        $internal = $request->boolean('internal');

        $this->service->staffMessage($rr, $request->user(), $request->input('body'), $request->file('files', []), $internal, $request->integer('reply_to_id') ?: null);

        return $this->backToChat($rr)->with('success', $internal ? 'Note saved (the student cannot see it).' : 'Message sent to the student.');
    }

    public function updateMessage(Request $request, ResearchRequest $researchRequest, ResearchRequestMessage $message): RedirectResponse
    {
        $rr = $this->mine($request, $researchRequest);
        $request->validate(['edit_body' => ['nullable', 'string', 'max:5000']]);

        try {
            $this->service->editStaffMessage($rr, $request->user(), $message, $request->input('edit_body'));
        } catch (ValidationException $e) {
            return $this->backToChat($rr)->withInput()->withErrors(['edit_body' => $e->getMessage()]);
        }

        return $this->backToChat($rr)->with('success', 'Message updated.');
    }

    public function destroyMessage(Request $request, ResearchRequest $researchRequest, ResearchRequestMessage $message): RedirectResponse
    {
        $rr = $this->mine($request, $researchRequest);
        $this->service->deleteStaffMessage($rr, $request->user(), $message);

        return $this->backToChat($rr)->with('success', 'Message deleted.');
    }

    public function deliver(Request $request, ResearchRequest $researchRequest): RedirectResponse
    {
        $rr = $this->mine($request, $researchRequest);
        abort_unless($rr->isActive(), 403, 'This work is closed.');
        $data = $request->validate([
            'kind' => ['required', Rule::in(['draft', 'final'])],
            'note' => ['nullable', 'string', 'max:500'],
            'files' => ['required', 'array', 'min:1', 'max:'.ResearchRequestFile::MAX_FILES],
            'files.*' => ResearchRequestFile::rule(),
        ]);

        $this->service->deliver($rr, $request->user(), $data['kind'], $request->file('files', []), $data['note'] ?? null);

        return back()->with('success', $data['kind'] === 'final' ? 'Final work delivered. The student was told.' : 'Draft shared with the student.');
    }

    public function stage(Request $request, ResearchRequest $researchRequest): RedirectResponse
    {
        $rr = $this->mine($request, $researchRequest);
        abort_unless($rr->isActive(), 403, 'This work is closed.');
        $data = $request->validate([
            'stage_id' => ['required', 'integer', Rule::in($this->stages()->pluck('id')->all())],
            // 100% closes the work and unlocks downloads: that is not the instructor's call.
            'progress' => ['nullable', 'integer', 'min:0', 'max:99'],
            'note' => ['nullable', 'string', 'max:3000'],
        ]);

        $this->service->moveStage(
            $rr, $request->user(), ResearchRequestStage::query()->findOrFail($data['stage_id']),
            isset($data['progress']) ? (int) $data['progress'] : null, $data['note'] ?? null,
        );

        return back()->with('success', 'Progress updated.');
    }

    public function file(Request $request, ResearchRequest $researchRequest, ResearchRequestFile $file)
    {
        $rr = $this->mine($request, $researchRequest);
        abort_unless((int) $file->research_request_id === (int) $rr->id, 404);
        abort_unless(Storage::disk(ResearchRequestFile::DISK)->exists($file->path), 404, 'This file is no longer on the server.');

        return Storage::disk(ResearchRequestFile::DISK)->download($file->path, $file->nameForInstructor($rr));
    }

    private function mine(Request $request, ResearchRequest $rr): ResearchRequest
    {
        abort_unless((int) $rr->assigned_to === (int) $request->user()->id, 404);

        return $rr;
    }

    /** Stages an instructor may move the work to: not the price step, not closing. */
    private function stages()
    {
        return ResearchRequestStage::flow()
            ->reject(fn (ResearchRequestStage $s) => $s->isClosed() || $s->key === ResearchRequestStage::QUOTED)
            ->values();
    }

    private function backToChat(ResearchRequest $rr): RedirectResponse
    {
        return redirect()->to(route('admin.research-supervision.show', $rr).'#messages');
    }
}
