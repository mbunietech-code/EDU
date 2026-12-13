<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Support\ProfilePhoto;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function edit()
    {
        return view('user.profile.edit');
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'institution' => ['nullable', 'string', 'max:160'],
            'country' => ['nullable', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:300'],
            'photo' => ProfilePhoto::rule(),
            'remove_photo' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $data = collect($validated)->except(['photo', 'remove_photo'])->all();

        // Any picture goes in as a small WebP; the old one is deleted so the server never fills up.
        if ($request->hasFile('photo')) {
            $new = ProfilePhoto::store($request->file('photo'), 'private', 'avatars');
            if ($user->avatar_path) {
                Storage::disk('private')->delete($user->avatar_path);
            }
            $data['avatar_path'] = $new;
        } elseif ($request->boolean('remove_photo') && $user->avatar_path) {
            Storage::disk('private')->delete($user->avatar_path);
            $data['avatar_path'] = null;
        }

        $user->forceFill($data)->save();

        return back()->with('success', 'Profile updated successfully.');
    }

    /** A person asks to change their own HR details; HR approves them first. */
    public function updateHr(Request $request, \App\Hr\Services\ProfileChangeService $changes)
    {
        $person = $request->user()->person;
        abort_unless($person, 403, 'Your login is not linked to an HR record yet.');

        $sent = $changes->request($person, $request->validate($changes::rules()));

        return back()->with('success', $sent ? 'Sent to HR for approval.' : 'Nothing was changed.');
    }

    /** A new sign-in email; your password confirms it is you. */
    public function updateEmail(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255', 'unique:users,email,' . auth()->id()],
            'email_password' => ['required', 'current_password'],
        ], [], ['email_password' => 'password']);

        $user = auth()->user();
        $old = $user->email;
        $user->update(['email' => $validated['email']]);

        if ($old !== $user->email) {
            \App\Models\ActivityLog::log('user_email_changed', 'User', $user->id, ['from' => $old, 'to' => $user->email]);
        }

        return back()->with('success', 'Email updated. Use it the next time you sign in.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        auth()->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Password updated successfully.');
    }
}