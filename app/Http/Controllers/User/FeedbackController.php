<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\FeedbackReport;
use App\Support\ImageStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Tell us what is wrong or what to improve": goes straight to the team's feedback inbox. */
class FeedbackController extends Controller
{
    public function create(Request $request): View
    {
        return view('user.feedback', [
            'mine' => FeedbackReport::where('user_id', $request->user()->id)->latest()->take(15)->get(),
            'from' => $request->query('from'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', array_keys(FeedbackReport::TYPES))],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'page_url' => ['nullable', 'string', 'max:255'],
            'screenshot' => ImageStore::rule(6144),
        ]);

        FeedbackReport::create([
            'user_id' => $request->user()->id,
            'type' => $data['type'],
            'message' => trim($data['message']),
            'page_url' => $data['page_url'] ?? null,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            'screenshot_path' => $request->hasFile('screenshot')
                ? ImageStore::store($request->file('screenshot'), FeedbackReport::DISK, 'feedback', 1600, 72, false, 'screenshot')
                : null,
        ]);

        return redirect()->route('user.feedback.create')->with('success', 'Thank you! Our team received your feedback and will read it.');
    }
}
