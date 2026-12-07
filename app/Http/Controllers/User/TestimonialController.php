<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Testimonial;
use App\Support\ProfilePhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/** The customer writes one testimonial (with an optional photo). It goes live on the home page only after an admin approves it. */
class TestimonialController extends Controller
{
    public function show(Request $request): View
    {
        return view('user.testimonial', ['testimonial' => Testimonial::where('user_id', $request->user()->id)->first()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if($request->user()->isGuest(), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'min:20', 'max:700'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'role_label' => ['nullable', 'string', 'max:120'],
            'photo' => ProfilePhoto::rule(),
            'remove_photo' => ['nullable', 'boolean'],
        ]);

        $t = Testimonial::firstOrNew(['user_id' => $request->user()->id]);

        if ($request->hasFile('photo')) {
            if ($t->photo_path) {
                Storage::disk(Testimonial::DISK)->delete($t->photo_path);
            }
            $t->photo_path = ProfilePhoto::store($request->file('photo'), Testimonial::DISK, 'testimonials');
        } elseif ($request->boolean('remove_photo') && $t->photo_path) {
            Storage::disk(Testimonial::DISK)->delete($t->photo_path);
            $t->photo_path = null;
        }

        $t->fill([
            'body' => trim($data['body']),
            'rating' => (int) $data['rating'],
            'role_label' => $data['role_label'] ?? null,
            // Any edit goes back to review so nothing unchecked appears on the home page.
            'status' => Testimonial::PENDING,
            'is_featured' => false,
            'approved_at' => null,
            'admin_note' => null,
        ])->save();

        return redirect()->route('user.testimonial.show')->with('success', 'Thank you! Your story was sent to our team. It will appear on the home page once approved.');
    }
}
