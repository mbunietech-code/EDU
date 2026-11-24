<?php

namespace App\Digital\Http\Controllers;

use App\Digital\Http\Middleware\EnsureDigitalUnlocked;
use App\Digital\Support\Audit;
use App\Digital\Support\DmSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Digital Marketing passcode for super admins and executives. Stored hashed; attempts are rate-limited and audited. */
class PasscodeController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        if (! EnsureDigitalUnlocked::required($user) || $request->session()->has('dm_unlocked_at') && $this->fresh($request)) {
            return redirect()->route('dm.dashboard');
        }

        return view('dm.passcode', ['isSet' => (bool) DmSettings::get('passcode_hash'), 'canSet' => $user->isSuperAdmin()]);
    }

    public function verify(Request $request)
    {
        $user = $request->user();
        abort_unless(EnsureDigitalUnlocked::required($user), 403);
        $request->validate(['passcode' => ['required', 'digits:6']]);
        $hash = DmSettings::get('passcode_hash');
        abort_unless($hash, 422, 'No Digital Marketing passcode is set yet.');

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

    /** First-time setup and change: super admins only; changing needs the current passcode. */
    public function save(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin(), 403, 'Only a super admin can set the Digital Marketing passcode.');
        $data = $request->validate(['passcode' => ['required', 'digits:6', 'confirmed'], 'current' => ['nullable', 'digits:6']]);
        $hash = DmSettings::get('passcode_hash');
        if ($hash && ! Hash::check((string) ($data['current'] ?? ''), $hash)) {
            Audit::log('auth.passcode_change_failed', null, "User #{$user->id} {$user->name} gave a wrong current passcode");

            return back()->withErrors(['current' => 'The current passcode is wrong.']);
        }
        DmSettings::set('passcode_hash', Hash::make($data['passcode']));
        $request->session()->put('dm_unlocked_at', time());
        Audit::log($hash ? 'auth.passcode_changed' : 'auth.passcode_set', null, "User #{$user->id} {$user->name} ".($hash ? 'changed' : 'set').' the Digital Marketing passcode');

        return redirect()->route('dm.dashboard')->with('success', 'Digital Marketing passcode saved.');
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
