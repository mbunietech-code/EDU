<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Http\Middleware\EnsureFinanceUnlocked;
use App\Finance\Support\Audit;
use App\Finance\Support\FinanceSettings;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Finance passcode. Everyone who needs one (super admins, executives) sets their OWN 6-digit code;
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
        if (! EnsureFinanceUnlocked::required($user) || $request->session()->has('fin_unlocked_at') && $this->fresh($request)) {
            return redirect()->route('fin.home');
        }

        return view('finance.passcode', ['isSet' => (bool) FinanceSettings::get(self::keyFor($user))]);
    }

    public function verify(Request $request)
    {
        $user = $request->user();
        abort_unless(EnsureFinanceUnlocked::required($user), 403);
        $request->validate(['passcode' => ['required', 'digits:6']]);
        $hash = FinanceSettings::get(self::keyFor($user));
        if (! $hash) {
            return redirect()->route('fin.passcode');   // none yet: the page offers "set your passcode"
        }

        $key = 'fin-passcode:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            Audit::log('auth.passcode_locked', null, "User #{$user->id} {$user->name} locked out of Finance (too many wrong passcodes)");

            return back()->withErrors(['passcode' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        if (! Hash::check($request->input('passcode'), $hash)) {
            RateLimiter::hit($key, 300);
            Audit::log('auth.passcode_failed', null, "User #{$user->id} {$user->name} entered a wrong Finance passcode");

            return back()->withErrors(['passcode' => 'Incorrect passcode.']);
        }
        RateLimiter::clear($key);
        $request->session()->put('fin_unlocked_at', time());
        Audit::log('auth.passcode_ok', null, "User #{$user->id} {$user->name} unlocked Finance");

        return redirect($request->session()->pull('fin_intended', route('fin.home')));
    }

    /** First-time setup and change of your own passcode; changing needs the current one. */
    public function save(Request $request)
    {
        $user = $request->user();
        abort_unless(EnsureFinanceUnlocked::required($user), 403, 'Your role does not use an Finance passcode.');
        $data = $request->validate(['passcode' => ['required', 'digits:6', 'confirmed'], 'current' => ['nullable', 'digits:6']]);
        $hash = FinanceSettings::get(self::keyFor($user));
        if ($hash && ! Hash::check((string) ($data['current'] ?? ''), $hash)) {
            Audit::log('auth.passcode_change_failed', null, "User #{$user->id} {$user->name} gave a wrong current passcode");

            return back()->withErrors(['current' => 'The current passcode is wrong.']);
        }
        FinanceSettings::set(self::keyFor($user), Hash::make($data['passcode']));
        $request->session()->put('fin_unlocked_at', time());
        Audit::log($hash ? 'auth.passcode_changed' : 'auth.passcode_set', null, "User #{$user->id} {$user->name} ".($hash ? 'changed' : 'set').' their Finance passcode');

        return redirect()->route('fin.home')->with('success', 'Your Finance passcode is saved.');
    }

    /** A super admin clears another person's forgotten passcode; they choose a new one at next entry. */
    public function reset(Request $request, User $user)
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'Only a super admin can reset a passcode.');
        abort_if($user->id === $request->user()->id, 403, 'Change your own passcode from your profile.');
        FinanceSettings::set(self::keyFor($user), null);
        Audit::log('auth.passcode_reset', null, "User #{$request->user()->id} {$request->user()->name} reset the Finance passcode of #{$user->id} {$user->name}");

        return back()->with('success', "{$user->name} will choose a new passcode at their next entry.");
    }

    public function lock(Request $request)
    {
        $request->session()->forget('fin_unlocked_at');
        Audit::log('auth.passcode_lock', null, "User #{$request->user()->id} {$request->user()->name} locked Finance");

        // "Back to admin" sends leave=1: the area is locked and the user goes back to where they came from.
        if ($request->boolean('leave')) {
            $u = $request->user();

            return redirect()->route($u->is_admin || $u->isSuperAdmin() ? 'admin.dashboard' : 'dashboard');
        }

        return redirect()->route('fin.passcode');
    }

    private function fresh(Request $request): bool
    {
        return (time() - (int) $request->session()->get('fin_unlocked_at', 0)) < EnsureFinanceUnlocked::IDLE_SECONDS;
    }
}
