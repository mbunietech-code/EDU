<?php

namespace App\Finance\Http\Controllers;

use App\Finance\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $perms = collect(config('finance.permissions'))->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'on' => $user->financeCan($key)]);

        return view('finance.profile', compact('user', 'perms'));
    }

    public function password(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);
        $request->user()->update(['password' => Hash::make($data['password'])]);
        Audit::log('auth.password_changed', $request->user(), 'Password changed');

        return $this->done('Password updated.');
    }
}
