<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Spotlight;
use App\Models\Testimonial;
use App\Support\ProfilePhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** One admin page for what the home page shows about people: testimonials to approve, and Best-of-month/year spotlights. */
class TestimonialController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [Testimonial::PENDING, Testimonial::APPROVED, Testimonial::REJECTED], true)
            ? $request->query('status') : Testimonial::PENDING;

        return view('admin.testimonials.index', [
            'status' => $status,
            'testimonials' => Testimonial::with('user:id,name,email')->where('status', $status)->latest('updated_at')->paginate(15)->withQueryString(),
            'counts' => Testimonial::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
            'spotlights' => Spotlight::orderByDesc('period')->orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function approve(Testimonial $testimonial): RedirectResponse
    {
        $testimonial->forceFill(['status' => Testimonial::APPROVED, 'approved_at' => now(), 'admin_note' => null])->save();

        return back()->with('success', 'Approved: it is now on the home page.');
    }

    public function reject(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:500']]);
        $testimonial->forceFill(['status' => Testimonial::REJECTED, 'is_featured' => false, 'approved_at' => null, 'admin_note' => $data['admin_note'] ?? null])->save();

        return back()->with('success', 'Rejected.');
    }

    public function feature(Testimonial $testimonial): RedirectResponse
    {
        abort_unless($testimonial->status === Testimonial::APPROVED, 422);
        $testimonial->forceFill(['is_featured' => ! $testimonial->is_featured])->save();

        return back()->with('success', $testimonial->is_featured ? 'Pinned first on the home page.' : 'Unpinned.');
    }

    public function destroy(Testimonial $testimonial): RedirectResponse
    {
        $testimonial->delete();

        return back()->with('success', 'Deleted.');
    }

    public function storeSpotlight(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'user_email' => ['nullable', 'email', 'exists:users,email'],
            'kind' => ['required', 'in:month,year'],
            'month' => ['required', 'date_format:Y-m'],
            'title' => ['required', 'string', 'max:120'],
            'motivation' => ['nullable', 'string', 'max:400'],
            'photo' => ProfilePhoto::rule(),
        ]);

        $period = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->startOfMonth();
        if ($data['kind'] === 'year') {
            $period = $period->startOfYear();
        }

        Spotlight::create([
            'user_id' => ! empty($data['user_email']) ? \App\Models\User::where('email', $data['user_email'])->value('id') : null,
            'display_name' => $data['display_name'],
            'kind' => $data['kind'],
            'period' => $period->toDateString(),
            'title' => $data['title'],
            'motivation' => $data['motivation'] ?? null,
            'photo_path' => $request->hasFile('photo') ? ProfilePhoto::store($request->file('photo'), Spotlight::DISK, 'spotlights') : null,
            'is_published' => true,
        ]);

        return redirect()->route('admin.testimonials.index', ['#spotlight'])->with('success', 'Added to the home page.');
    }

    public function toggleSpotlight(Spotlight $spotlight): RedirectResponse
    {
        $spotlight->forceFill(['is_published' => ! $spotlight->is_published])->save();

        return back()->with('success', $spotlight->is_published ? 'Shown on the home page.' : 'Hidden from the home page.');
    }

    public function destroySpotlight(Spotlight $spotlight): RedirectResponse
    {
        $spotlight->delete();

        return back()->with('success', 'Removed.');
    }
}
