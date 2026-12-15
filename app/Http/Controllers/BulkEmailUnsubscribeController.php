<?php

namespace App\Http\Controllers;

use App\Models\BulkEmailOptOut;
use App\Models\User;
use Illuminate\Http\Request;

/** The link in every bulk email: signed, so only the person's own link works. */
class BulkEmailUnsubscribeController extends Controller
{
    public function __invoke(Request $request, User $user)
    {
        if ($request->isMethod('post')) {
            BulkEmailOptOut::firstOrCreate(['email' => $user->email], ['created_at' => now()]);

            return view('emails.unsubscribed', ['done' => true, 'url' => $request->fullUrl()]);
        }

        return view('emails.unsubscribed', ['done' => BulkEmailOptOut::where('email', $user->email)->exists(), 'url' => $request->fullUrl()]);
    }
}
