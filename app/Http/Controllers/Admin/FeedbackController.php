<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FeedbackReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** The team's inbox for what customers report and suggest. */
class FeedbackController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [FeedbackReport::NEW, FeedbackReport::SEEN, FeedbackReport::RESOLVED], true) ? $request->query('status') : null;
        $type = array_key_exists((string) $request->query('type'), FeedbackReport::TYPES) ? $request->query('type') : null;

        return view('admin.feedback.index', [
            'status' => $status,
            'type' => $type,
            'items' => FeedbackReport::with('user:id,name,email')
                ->when($status, fn ($q) => $q->where('status', $status))
                ->when($type, fn ($q) => $q->where('type', $type))
                ->latest()->paginate(15)->withQueryString(),
            'counts' => FeedbackReport::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function update(Request $request, FeedbackReport $feedback): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:new,seen,resolved'],
            'admin_reply' => ['nullable', 'string', 'max:1500'],
        ]);

        $feedback->forceFill([
            'status' => $data['status'],
            'admin_reply' => $data['admin_reply'] ?? null,
            'resolved_at' => $data['status'] === FeedbackReport::RESOLVED ? ($feedback->resolved_at ?? now()) : null,
        ])->save();

        return back()->with('success', 'Feedback updated.');
    }

    public function screenshot(FeedbackReport $feedback)
    {
        abort_unless($feedback->screenshot_path && Storage::disk(FeedbackReport::DISK)->exists($feedback->screenshot_path), 404);

        return Storage::disk(FeedbackReport::DISK)->response($feedback->screenshot_path, null, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function destroy(FeedbackReport $feedback): RedirectResponse
    {
        if ($feedback->screenshot_path) {
            Storage::disk(FeedbackReport::DISK)->delete($feedback->screenshot_path);
        }
        $feedback->delete();

        return back()->with('success', 'Feedback deleted.');
    }
}
