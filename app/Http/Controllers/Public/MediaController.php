<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Spotlight;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Serves the small face photos from the private disk. A testimonial photo is public only once approved. */
class MediaController extends Controller
{
    public function testimonial(Request $request, Testimonial $testimonial)
    {
        $user = $request->user();
        $allowed = $testimonial->status === Testimonial::APPROVED
            || ($user && ((int) $user->id === (int) $testimonial->user_id || $user->is_admin));
        abort_unless($allowed && $testimonial->photo_path, 404);

        return $this->image(Testimonial::DISK, $testimonial->photo_path, $testimonial->status === Testimonial::APPROVED);
    }

    /** A profile photo is private: only its owner and admins can see it. */
    public function avatar(Request $request, User $user)
    {
        $viewer = $request->user();
        abort_unless($viewer && ((int) $viewer->id === (int) $user->id || $viewer->is_admin) && $user->avatar_path, 404);

        return $this->image('private', $user->avatar_path, false);
    }

    public function spotlight(Spotlight $spotlight)
    {
        abort_unless($spotlight->is_published && $spotlight->photo_path, 404);

        return $this->image(Spotlight::DISK, $spotlight->photo_path, true);
    }

    private function image(string $disk, string $path, bool $public)
    {
        abort_unless(Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response($path, null, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => $public ? 'public, max-age=86400' : 'private, max-age=300',
        ]);
    }
}
