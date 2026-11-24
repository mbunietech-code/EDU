<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Http\Middleware\EnsureDigitalUnlocked;
use App\Digital\Support\Audit;
use App\Digital\Support\DmSettings;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Digital Marketing passcode. Everyone who needs one (super admins and admins) sets their OWN 6-digit code;
 * it is stored hashed per user, attempts are rate-limited and everything is audited.
 * A super admin can clear someone else's passcode (forgotten code); that person sets a new one.
 */
class PasscodeController extends Controller
{
    public static function keyFor(User $user): string
    {
        return 'passcode_u'.$user->id;
    }

    public function show(Request $request)
    {
        $user = $request->user();
        if (! EnsureDigitalUnlocked::required($user) || $request->session()->has('dm_unlocked_at') && $this->fresh($request)) {
            return redirect()->route('dm.dashboard');
        }

        return view('dm.passcode', ['isSet' => (bool) DmSettings::get(self::keyFor($user))]);
    }

    public function verify(Request $request)
    {
        $user = $request->user();
        abort_unless(EnsureDigitalUnlocked::required($user), 403);
        $request->validate(['passcode' => ['required', 'digits:6']]);
        $hash = DmSettings::get(self::keyFor($user));
        if (! $hash) {
            return redirect()->route('dm.passcode');   // none yet: the page offers "set your passcode"
        }

        $key = 'dm-passcode:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            Audit::log('auth.passcode_locked', null, "User #{$user->id} {$user->name} locked out of Digital Marketing (too many wrong passcodes)");

            return back()->withErrors(['passcode' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        if (! Hash::check($request->input('passcode'), $hash)) {
            RateLimiter::hit($key, 300);
            Audit::log('auth.passcode_failed', null, "User #{$user->id} {$user->name} entered a wrong Digital Marketing passcode");

            return back()->withErrors(['passcode' => 'Incorrect passcode.']);
        }
        RateLimiter::clear($key);
        $request->session()->put('dm_unlocked_at', time());
        Audit::log('auth.passcode_ok', null, "User #{$user->id} {$user->name} unlocked Digital Marketing");

        return redirect($request->session()->pull('dm_intended', route('dm.dashboard')));
    }

    /** First-time setup and change of your own passcode; changing needs the current one. */
    public function save(Request $request)
    {
        $user = $request->user();
        abort_unless(EnsureDigitalUnlocked::required($user), 403, 'Your role does not use an Digital Marketing passcode.');
        $data = $request->validate(['passcode' => ['required', 'digits:6', 'confirmed'], 'current' => ['nullable', 'digits:6']]);
        $hash = DmSettings::get(self::keyFor($user));
        if ($hash && ! Hash::check((string) ($data['current'] ?? ''), $hash)) {
            Audit::log('auth.passcode_change_failed', null, "User #{$user->id} {$user->name} gave a wrong current passcode");

            return back()->withErrors(['current' => 'The current passcode is wrong.']);
        }
        DmSettings::set(self::keyFor($user), Hash::make($data['passcode']));
        $request->session()->put('dm_unlocked_at', time());
        Audit::log($hash ? 'auth.passcode_changed' : 'auth.passcode_set', null, "User #{$user->id} {$user->name} ".($hash ? 'changed' : 'set').' their Digital Marketing passcode');

        return redirect()->route('dm.dashboard')->with('success', 'Your Digital Marketing passcode is saved.');
    }

    /** A super admin clears another person's forgotten passcode; they choose a new one at next entry. */
    public function reset(Request $request, User $user)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a super admin can reset a passcode.');
        abort_if($user->id === $request->user()->id, 403, 'Change your own passcode from your profile.');
        DmSettings::set(self::keyFor($user), null);
        Audit::log('auth.passcode_reset', null, "User #{$request->user()->id} {$request->user()->name} reset the Digital Marketing passcode of #{$user->id} {$user->name}");

        return back()->with('success', "{$user->name} will choose a new passcode at their next entry.");
    }

    public function lock(Request $request)
    {
        $request->session()->forget('dm_unlocked_at');
        Audit::log('auth.passcode_lock', null, "User #{$request->user()->id} {$request->user()->name} locked Digital Marketing");

        // "Back to admin" sends leave=1: the area is locked and the user goes back to where they came from.
        if ($request->boolean('leave')) {
            $u = $request->user();

            return redirect()->route($u->is_admin || $u->isSuperAdmin() ? 'admin.dashboard' : 'dashboard');
        }

        return redirect()->route('dm.passcode');
    }

    private function fresh(Request $request): bool
    {
        return (time() - (int) $request->session()->get('dm_unlocked_at', 0)) < EnsureDigitalUnlocked::IDLE_SECONDS;
    }
}
